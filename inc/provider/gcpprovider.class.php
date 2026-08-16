<?php

/**
 * -------------------------------------------------------------------------
 * Cloud for Storage plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * Copyright (C) 2026 __AUTHOR__
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 __AUTHOR__
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/cloud4storage
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Cloud4Storage\Provider;

use Google\Cloud\Storage\StorageClient;

/**
 * Google Cloud Storage provider.
 *
 * Credentials are resolved in the following order:
 *   1. GOOGLE_APPLICATION_CREDENTIALS environment variable.
 *   2. `gcp_sa_json_path` config key (absolute path to a service-account JSON).
 *   3. `gcp_sa_json_encrypted` config key (inline JSON, decrypted at runtime).
 *   4. Application Default Credentials.
 */
class GcpProvider extends AbstractProvider
{
    private StorageClient $client;

    private string $bucket = '';

    /** @var list<string> Temporary credential files to clean up on shutdown. */
    private array $temporaryFiles = [];

    public static function key(): string
    {
        return 'gcp';
    }

    public function authenticate(): static
    {
        $projectId = (string) ($this->config->getConfigValue('gcp_project_id') ?? '');
        $this->bucket = (string) ($this->config->getConfigValue('gcp_bucket') ?? '');

        if ($projectId === '') {
            throw new \RuntimeException('Cloud for Storage: GCP project ID is not configured.');
        }

        if ($this->bucket === '') {
            throw new \RuntimeException('Cloud for Storage: GCP bucket is not configured.');
        }

        $options = ['projectId' => $projectId];

        $keyFile = $this->resolveCredentialsPath();
        if ($keyFile !== null) {
            $options['keyFilePath'] = $keyFile;
        }

        $this->client = new StorageClient($options);

        return $this;
    }

    public function upload(string $localPath, string $objectKey): string
    {
        $this->requireClient();

        $key = $objectKey;

        $resource = fopen($localPath, 'rb');
        if ($resource === false) {
            throw new \RuntimeException(sprintf('Cloud for Storage: cannot open "%s" for reading.', $localPath));
        }

        try {
            $this->client->bucket($this->bucket)->upload($resource, [
                'name'     => $key,
                'metadata' => ['storageClass' => $this->nativeTier],
            ]);
        } finally {
            fclose($resource);
        }

        return $this->signedUrl($key);
    }

    public function download(string $objectKey): string
    {
        $this->requireClient();

        return $this->signedUrl($objectKey);
    }

    public function delete(string $objectKey): bool
    {
        $this->requireClient();

        try {
            $this->client->bucket($this->bucket)->object($objectKey)->delete();

            return true;
        } catch (\Throwable $e) {
            Toolbox::logDebug(sprintf('Cloud for Storage: GCS delete failed: %s', $e->getMessage()));

            return false;
        }
    }

    public function exists(string $objectKey): bool
    {
        $this->requireClient();

        try {
            return $this->client->bucket($this->bucket)->object($objectKey)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function testConnection(): array
    {
        try {
            $this->authenticate();
            $bucket = $this->client->bucket($this->bucket);
            $bucket->exists();

            return [
                'success' => true,
                'message' => sprintf(
                    'Connected to GCS bucket "%s" (project %s).',
                    $this->bucket,
                    (string) ($this->config->getConfigValue('gcp_project_id') ?? '')
                ),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function setObjectTier(string $objectKey, string $tier): bool
    {
        $this->requireClient();

        try {
            $object = $this->client->bucket($this->bucket)->object($objectKey);
            $object->rewrite($object, ['storageClass' => $this->resolveTier($tier)]);

            return true;
        } catch (\Throwable $e) {
            Toolbox::logDebug(sprintf('Cloud for Storage: GCS tier change failed: %s', $e->getMessage()));

            return false;
        }
    }

    private function signedUrl(string $key): string
    {
        $object = $this->client->bucket($this->bucket)->object($key);

        return $object->signedUrl(new \DateTime('+1 hour'), ['version' => 'v4']);
    }

    /**
     * Resolve which credentials file the StorageClient should use.
     *
     * @return string|null Absolute path to use, or null to rely on ADC/env.
     */
    private function resolveCredentialsPath(): ?string
    {
        $envPath = getenv('GOOGLE_APPLICATION_CREDENTIALS');
        if (is_string($envPath) && $envPath !== '') {
            return null;
        }

        $configuredPath = $this->config->getConfigValue('gcp_sa_json_path');
        if (is_string($configuredPath) && $configuredPath !== '' && is_file($configuredPath)) {
            return $configuredPath;
        }

        $inlineJson = $this->config->getSecret('gcp_sa_json_encrypted');
        if (is_string($inlineJson) && $inlineJson !== '') {
            return $this->writeTemporaryCredentials($inlineJson);
        }

        return null;
    }

    /**
     * Write an inline service-account JSON blob to a temporary, restricted file.
     */
    private function writeTemporaryCredentials(string $json): string
    {
        json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $path = tempnam(sys_get_temp_dir(), 'glpi_cs_gcp_');
        if ($path === false) {
            throw new \RuntimeException('Cloud for Storage: cannot create temporary credentials file.');
        }

        if (file_put_contents($path, $json) === false) {
            throw new \RuntimeException('Cloud for Storage: cannot write temporary credentials file.');
        }

        chmod($path, 0600);

        $this->temporaryFiles[] = $path;
        $this->registerCleanup();

        return $path;
    }

    private function registerCleanup(): void
    {
        register_shutdown_function(function (array $files): void {
            foreach ($files as $file) {
                if (is_string($file) && file_exists($file)) {
                    @unlink($file);
                }
            }
        }, $this->temporaryFiles);
    }

    private function requireClient(): void
    {
        if (!isset($this->client)) {
            $this->authenticate();
        }
    }
}
