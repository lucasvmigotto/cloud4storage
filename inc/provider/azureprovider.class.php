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
 * the Free Software Foundation, either version 2 of the License, or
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
 * @license   GPL-2.0-or-later https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/pluginsGLPI/cloud4storage
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Cloud4Storage\Provider;

use GuzzleHttp\Client as GuzzleClient;
use MicrosoftAzure\Storage\Blob\BlobRestProxy;
use MicrosoftAzure\Storage\Blob\Models\CreateBlockBlobOptions;
use MicrosoftAzure\Storage\Blob\Models\SetBlobTierOptions;

/**
 * Azure Blob Storage provider.
 *
 * Authentication uses an Entra ID (Azure AD) app registration via the
 * client-credentials OAuth2 flow. The microsoft/azure-storage-blob SDK
 * authenticates storage requests with the resulting bearer token through
 * BlobRestProxy::createBlobServiceWithTokenCredential().
 *
 * Signed download URLs are produced as user-delegation SAS tokens. This
 * requires the app registration to be granted the
 * "Storage Blob Data Delegator" RBAC role on the storage account.
 */
class AzureProvider extends AbstractProvider
{
    /** Storage REST API version used for the user-delegation key. */
    private const SDK_VERSION = '2020-02-10';

    /** OAuth2 scope for Azure Storage. */
    private const TOKEN_SCOPE = 'https://storage.azure.com/.default';

    private BlobRestProxy $client;

    private string $accountName = '';

    private string $container = '';

    private string $token = '';

    private int $tokenExpiry = 0;

    private string $tenantId = '';

    private string $clientId = '';

    private string $clientSecret = '';

    public static function key(): string
    {
        return 'azure';
    }

    public function authenticate(): static
    {
        $this->accountName = (string) ($this->config->getConfigValue('azure_account_name') ?? '');
        $this->container   = (string) ($this->config->getConfigValue('azure_container') ?? '');
        $this->tenantId    = (string) ($this->config->getConfigValue('azure_tenant_id') ?? '');
        $this->clientId    = (string) ($this->config->getConfigValue('azure_client_id') ?? '');
        $this->clientSecret = (string) ($this->config->getSecret('azure_client_secret_encrypted') ?? '');

        if ($this->accountName === '') {
            throw new \RuntimeException('Cloud for Storage: Azure account name is not configured.');
        }

        if ($this->container === '') {
            throw new \RuntimeException('Cloud for Storage: Azure container is not configured.');
        }

        if ($this->tenantId === '' || $this->clientId === '' || $this->clientSecret === '') {
            throw new \RuntimeException(
                'Cloud for Storage: Azure tenant ID, client ID and client secret are required.'
            );
        }

        $this->ensureTokenFresh();

        $connectionString = sprintf(
            'UseDevelopmentStorage=false;AccountName=%s;DefaultEndpointsProtocol=https;EndpointSuffix=core.windows.net',
            $this->accountName
        );

        $this->client = BlobRestProxy::createBlobServiceWithTokenCredential(
            $this->token,
            $connectionString,
            []
        );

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
            $options = new CreateBlockBlobOptions();
            $this->client->createBlockBlob($this->container, $key, $resource, $options);
        } finally {
            fclose($resource);
        }

        // The legacy SDK does not accept an access tier on block-blob upload,
        // so apply it right after the object is committed.
        if ($this->nativeTier !== 'Hot') {
            $this->applyTier($key, $this->nativeTier);
        }

        return $this->sasUrl($key);
    }

    public function download(string $objectKey): string
    {
        $this->requireClient();

        return $this->sasUrl($objectKey);
    }

    public function delete(string $objectKey): bool
    {
        $this->requireClient();

        try {
            $this->client->deleteBlob($this->container, $objectKey);

            return true;
        } catch (\Throwable $e) {
            Toolbox::logDebug(sprintf('Cloud for Storage: Azure delete failed: %s', $e->getMessage()));

            return false;
        }
    }

    public function exists(string $objectKey): bool
    {
        $this->requireClient();

        try {
            $this->client->getBlobProperties($this->container, $objectKey);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function testConnection(): array
    {
        try {
            $this->authenticate();
            $this->client->listBlobs($this->container);

            return [
                'success' => true,
                'message' => sprintf(
                    'Connected to Azure container "%s" on account "%s".',
                    $this->container,
                    $this->accountName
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
            $this->applyTier($objectKey, $this->resolveTier($tier));

            return true;
        } catch (\Throwable $e) {
            Toolbox::logDebug(sprintf('Cloud for Storage: Azure tier change failed: %s', $e->getMessage()));

            return false;
        }
    }

    /**
     * Set the access tier on an existing blob.
     */
    private function applyTier(string $key, string $nativeTier): void
    {
        $options = new SetBlobTierOptions();
        $options->setAccessTier($nativeTier);
        $this->client->setBlobTier($this->container, $key, $options);
    }

    /**
     * Acquire (and cache) an OAuth2 access token via the client-credentials flow.
     */
    private function ensureTokenFresh(): void
    {
        if ($this->token !== '' && time() < $this->tokenExpiry) {
            return;
        }

        $client = new GuzzleClient(['timeout' => 30]);

        $response = $client->post(
            sprintf('https://login.microsoftonline.com/%s/oauth2/v2.0/token', $this->tenantId),
            [
                'form_params' => [
                    'grant_type'    => 'client_credentials',
                    'client_id'     => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'scope'         => self::TOKEN_SCOPE,
                ],
            ]
        );

        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        if (!isset($data['access_token']) || !is_string($data['access_token'])) {
            throw new \RuntimeException('Cloud for Storage: unable to obtain an Azure access token.');
        }

        $this->token = $data['access_token'];
        $this->tokenExpiry = time() + (int) ($data['expires_in'] ?? 3600) - 60;
    }

    /**
     * Generate a user-delegation SAS query string for a blob.
     */
    private function sasUrl(string $objectKey): string
    {
        $this->ensureTokenFresh();

        $keyInfo = $this->getUserDelegationKey();

        $signedPermissions = 'r';
        $signedStart = '';
        $signedExpiry = gmdate('Y-m-d\TH:i:s\Z', time() + 3600);

        $canonicalizedResource = sprintf(
            '/blob/%s/%s/%s',
            $this->accountName,
            $this->container,
            $objectKey
        );

        $stringToSign = implode("\n", [
            $signedPermissions,
            $signedStart,
            $signedExpiry,
            $canonicalizedResource,
            $keyInfo['oid'],
            $keyInfo['tid'],
            $keyInfo['start'],
            $keyInfo['expiry'],
            $keyInfo['service'],
            $keyInfo['version'],
        ]) . "\n";

        $signature = base64_encode(
            hash_hmac('sha256', $stringToSign, base64_decode($keyInfo['value'], true), true)
        );

        $params = [
            'sv'    => $keyInfo['version'],
            'sr'    => 'b',
            'sp'    => $signedPermissions,
            'se'    => $signedExpiry,
            'spr'   => 'https',
            'skoid' => $keyInfo['oid'],
            'sktid' => $keyInfo['tid'],
            'skt'   => $keyInfo['start'],
            'ske'   => $keyInfo['expiry'],
            'sks'   => $keyInfo['service'],
            'skv'   => $keyInfo['version'],
            'sig'   => $signature,
        ];

        $baseUrl = sprintf(
            'https://%s.blob.core.windows.net/%s/%s',
            $this->accountName,
            $this->container,
            $this->encodePath($objectKey)
        );

        return $baseUrl . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Request a user-delegation key from the Blob service (REST call).
     *
     * @return array{value: string, oid: string, tid: string, start: string, expiry: string, service: string, version: string}
     */
    private function getUserDelegationKey(): array
    {
        $url = sprintf(
            'https://%s.blob.core.windows.net/?restype=service&comp=userdelegationkey',
            $this->accountName
        );

        $start  = gmdate('Y-m-d\TH:i:s\Z', time() - 300);
        $expiry = gmdate('Y-m-d\TH:i:s\Z', time() + 604800);

        $body = sprintf('<KeyInfo><Start>%s</Start><Expiry>%s</Expiry></KeyInfo>', $start, $expiry);

        $client = new GuzzleClient(['timeout' => 30]);

        $response = $client->post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->token,
                'x-ms-version'  => self::SDK_VERSION,
                'Content-Type'  => 'application/xml',
            ],
            'body' => $body,
        ]);

        return $this->parseUserDelegationKey((string) $response->getBody());
    }

    /**
     * Parse the Get User Delegation Key response without a DOM extension.
     *
     * @return array{value: string, oid: string, tid: string, start: string, expiry: string, service: string, version: string}
     */
    private function parseUserDelegationKey(string $xml): array
    {
        $field = static function (string $tag) use ($xml): string {
            if (preg_match('/<' . $tag . '>(.*?)<\/' . $tag . '>/s', $xml, $m) === 1) {
                return trim($m[1]);
            }

            return '';
        };

        $result = [
            'value'   => $field('Value'),
            'oid'     => $field('SignedOid'),
            'tid'     => $field('SignedTid'),
            'start'   => $field('SignedStart'),
            'expiry'  => $field('SignedExpiry'),
            'service' => $field('SignedService'),
            'version' => $field('SignedVersion'),
        ];

        if ($result['value'] === '' || $result['oid'] === '' || $result['tid'] === '') {
            throw new \RuntimeException('Cloud for Storage: invalid user delegation key response.');
        }

        return $result;
    }

    /**
     * URL-encode an object key while preserving the path separators.
     */
    private function encodePath(string $objectKey): string
    {
        $segments = explode('/', $objectKey);

        return implode('/', array_map('rawurlencode', $segments));
    }

    private function requireClient(): void
    {
        if (!isset($this->client)) {
            $this->authenticate();
        }
    }
}
