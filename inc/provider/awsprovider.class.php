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

use Aws\Credentials\AssumeRoleCredentialProvider;
use Aws\Credentials\CredentialProvider;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Aws\Sts\StsClient;

/**
 * Amazon S3 provider (IAM Role authentication only).
 *
 * No static access/secret keys are accepted: authentication relies on the
 * standard AWS credential chain (environment, instance profile, ECS task role)
 * and, optionally, an explicit IAM role ARN assumed through STS.
 */
class AwsProvider extends AbstractProvider
{
    private S3Client $client;

    private string $region = '';

    private string $bucket = '';

    public static function key(): string
    {
        return 'aws';
    }

    public function authenticate(): static
    {
        $this->region = (string) ($this->config->getConfigValue('aws_region') ?? '');
        $this->bucket = (string) ($this->config->getConfigValue('aws_bucket') ?? '');

        if ($this->region === '') {
            throw new \RuntimeException('Cloud for Storage: AWS region is not configured.');
        }

        if ($this->bucket === '') {
            throw new \RuntimeException('Cloud for Storage: AWS bucket is not configured.');
        }

        $baseProvider = CredentialProvider::defaultProvider();

        $roleArn = $this->config->getConfigValue('aws_role_arn');
        if (is_string($roleArn) && $roleArn !== '') {
            $sts = new StsClient([
                'region'    => $this->region,
                'version'   => '2011-06-15',
                'credentials' => $baseProvider,
            ]);

            $credentials = new AssumeRoleCredentialProvider([
                'client' => $sts,
                'assume_role_params' => [
                    'RoleArn'         => $roleArn,
                    'RoleSessionName' => 'glpi-cloud4storage-' . substr(md5((string) time()), 0, 8),
                ],
            ]);
        } else {
            $credentials = $baseProvider;
        }

        $this->client = new S3Client([
            'region'      => $this->region,
            'version'     => '2006-03-01',
            'credentials' => $credentials,
        ]);

        return $this;
    }

    public function upload(string $localPath, string $objectKey): string
    {
        $this->requireClient();

        $key = $objectKey;

        $this->client->putObject([
            'Bucket'       => $this->bucket,
            'Key'          => $key,
            'SourceFile'   => $localPath,
            'StorageClass' => $this->nativeTier,
        ]);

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
            $this->client->deleteObject([
                'Bucket' => $this->bucket,
                'Key'    => $objectKey,
            ]);
        } catch (S3Exception $e) {
            Toolbox::logDebug(sprintf('Cloud for Storage: S3 delete failed: %s', $e->getMessage()));

            return false;
        }

        return true;
    }

    public function exists(string $objectKey): bool
    {
        $this->requireClient();

        try {
            return $this->client->doesObjectExist($this->bucket, $objectKey);
        } catch (S3Exception $e) {
            return false;
        }
    }

    public function testConnection(): array
    {
        try {
            $this->authenticate();
            $this->client->headBucket(['Bucket' => $this->bucket]);

            return [
                'success' => true,
                'message' => sprintf(
                    'Connected to S3 bucket "%s" (region %s).',
                    $this->bucket,
                    $this->region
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

        $key = $objectKey;

        try {
            $this->client->copyObject([
                'Bucket'            => $this->bucket,
                'Key'               => $key,
                'CopySource'        => $this->bucket . '/' . $key,
                'StorageClass'      => $this->resolveTier($tier),
                'MetadataDirective' => 'COPY',
            ]);
        } catch (S3Exception $e) {
            Toolbox::logDebug(sprintf('Cloud for Storage: S3 tier change failed: %s', $e->getMessage()));

            return false;
        }

        return true;
    }

    /**
     * Build a pre-signed GET URL with a one-hour expiry.
     */
    private function signedUrl(string $key): string
    {
        $command = $this->client->getCommand('GetObject', [
            'Bucket' => $this->bucket,
            'Key'    => $key,
        ]);

        $request = $this->client->createPresignedRequest($command, '+1 hour');

        return (string) $request->getUri();
    }

    private function requireClient(): void
    {
        if (!isset($this->client)) {
            $this->authenticate();
        }
    }
}
