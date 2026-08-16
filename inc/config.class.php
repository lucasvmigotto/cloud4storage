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

/**
 * Configuration storage for the Cloud for Storage plugin.
 *
 * Manages a single-row configuration table. Values are resolved with the
 * following precedence:
 *   1. Database row value.
 *   2. Environment variable (see ENV_MAP).
 *   3. null (a warning is logged).
 *
 * Note on the class name: GLPI's plugin autoloader (isPluginItemType()) parses
 * class names of the form `Plugin<ucfirst(key)><Name>`. For the plugin key
 * `cloud4storage`, the correct, resolvable class name is therefore
 * `PluginCloud4storageConfig` (single internal capitalisation).
 */
class PluginCloud4storageConfig extends CommonDBTM
{
    public const TABLE = 'glpi_plugin_cloud4storage_configs';

    public const PROVIDER_AWS   = 'aws';
    public const PROVIDER_AZURE = 'azure';
    public const PROVIDER_GCP   = 'gcp';

    public const PROVIDERS = [
        self::PROVIDER_AWS,
        self::PROVIDER_AZURE,
        self::PROVIDER_GCP,
    ];

    public const TIER_HOT  = 'hot';
    public const TIER_COLD = 'cold';
    public const TIER_ICE  = 'ice';

    public const TIERS = [
        self::TIER_HOT,
        self::TIER_COLD,
        self::TIER_ICE,
    ];

    /** Environment variable prefix used for every value fallback. */
    private const ENV_PREFIX = 'GLPI_CLOUD4STORAGE_';

    /**
     * Map of config keys to environment variable suffixes.
     *
     * A suffix starting with "GOOGLE_" is a well-known, non-prefixed variable
     * (e.g. GOOGLE_APPLICATION_CREDENTIALS).
     *
     * @var array<string, string>
     */
    private const ENV_MAP = [
        'active_provider'            => 'ACTIVE_PROVIDER',
        'aws_region'                 => 'AWS_REGION',
        'aws_bucket'                 => 'AWS_BUCKET',
        'aws_role_arn'               => 'AWS_ROLE_ARN',
        'azure_account_name'         => 'AZURE_ACCOUNT_NAME',
        'azure_container'            => 'AZURE_CONTAINER',
        'azure_tenant_id'            => 'AZURE_TENANT_ID',
        'azure_client_id'            => 'AZURE_CLIENT_ID',
        // Stored encrypted in DB, but the env var carries a plain-text value.
        'azure_client_secret_encrypted' => 'AZURE_CLIENT_SECRET',
        'gcp_project_id'             => 'GCP_PROJECT_ID',
        'gcp_bucket'                 => 'GCP_BUCKET',
        // Standard GCP convention, no GLPI prefix.
        'gcp_sa_json_path'           => 'GOOGLE_APPLICATION_CREDENTIALS',
        // Stored encrypted in DB, but the env var carries a plain-text value.
        'gcp_sa_json_encrypted'      => 'GCP_SA_JSON',
        'storage_tier'               => 'STORAGE_TIER',
        'path_prefix'                => 'PATH_PREFIX',
    ];

    /** Keys whose database values are stored encrypted. */
    private const SECRET_KEYS = [
        'azure_client_secret_encrypted',
        'gcp_sa_json_encrypted',
    ];

    private static ?self $instance = null;

    /** @var array<string, mixed>|null Override values (used for transient/tests). */
    private ?array $override = null;

    /** @var array<string, mixed>|null Lazily loaded database row. */
    private ?array $row = null;

    /**
     * @param array<string, mixed>|null $override Transient values overriding the DB.
     */
    public function __construct(?array $override = null)
    {
        $this->override = $override;
    }

    /**
     * Return the shared configuration instance.
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Return the table name.
     */
    public static function getTableName(): string
    {
        return self::TABLE;
    }

    /**
     * Resolve a configuration value with the DB -> env -> null precedence.
     *
     * Secret keys are returned as stored (i.e. still encrypted when read from
     * the database); use {@see self::getSecret()} for a plain-text value.
     *
     * @param string $key Configuration key.
     *
     * @return mixed The raw value, or null when not configured.
     */
    public function getConfigValue(string $key): mixed
    {
        $value = $this->getRow()[$key] ?? null;

        if ($value !== null && $value !== '') {
            return $value;
        }

        $value = self::readEnv($key);
        if ($value !== null && $value !== '') {
            return $value;
        }

        Toolbox::logDebug(sprintf('Cloud for Storage: configuration key "%s" is not set', $key));

        return null;
    }

    /**
     * Resolve a secret (encrypted at rest) configuration value as plain text.
     *
     * The database value is decrypted on the fly; the environment fallback is
     * already plain text.
     *
     * @param string $key One of the encrypted secret keys.
     *
     * @return string|null Plain-text secret, or null when not configured.
     */
    public function getSecret(string $key): ?string
    {
        $value = $this->getRow()[$key] ?? null;

        if (is_string($value) && $value !== '') {
            // Database values are encrypted at rest; override values are
            // already plain text (used by the connection test endpoint).
            if ($this->override === null) {
                $plain = self::decrypt($value);
                if ($plain !== null && $plain !== '') {
                    return $plain;
                }
            } else {
                return $value;
            }
        }

        $plain = self::readEnv($key);
        if ($plain !== null && $plain !== '') {
            return $plain;
        }

        Toolbox::logDebug(sprintf('Cloud for Storage: secret key "%s" is not set', $key));

        return null;
    }

    /**
     * Return the fully resolved configuration as an associative array.
     *
     * Secrets are returned decrypted.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $config = [];
        foreach (array_keys(self::ENV_MAP) as $key) {
            $config[$key] = in_array($key, self::SECRET_KEYS, true)
                ? $this->getSecret($key)
                : $this->getConfigValue($key);
        }

        return $config;
    }

    /**
     * Return the currently active provider key ('aws', 'azure' or 'gcp').
     */
    public function getActiveProvider(): string
    {
        $provider = $this->getConfigValue('active_provider');
        if (!in_array($provider, self::PROVIDERS, true)) {
            $provider = self::PROVIDER_AWS;
        }

        return $provider;
    }

    /**
     * Normalise a form/request payload into a valid configuration input array.
     *
     * Friendly form field names for secrets (`azure_client_secret`,
     * `gcp_sa_json`) are mapped onto their encrypted storage keys.
     *
     * @param array<string, mixed> $post Raw request data.
     *
     * @return array<string, mixed>
     */
    public static function inputFromPost(array $post): array
    {
        $input = [];

        foreach (array_keys(self::ENV_MAP) as $key) {
            if (array_key_exists($key, $post)) {
                $input[$key] = $post[$key];
            }
        }

        if (array_key_exists('azure_client_secret', $post)) {
            $input['azure_client_secret_encrypted'] = $post['azure_client_secret'];
        }

        if (array_key_exists('gcp_sa_json', $post)) {
            $input['gcp_sa_json_encrypted'] = $post['gcp_sa_json'];
        }

        return $input;
    }

    /**
     * Validate a configuration input payload.
     *
     * @param array<string, mixed> $input Configuration values (post-normalisation).
     *
     * @return list<string> List of error messages (empty when valid).
     */
    public static function validate(array $input): array
    {
        $errors = [];

        $provider = (string) ($input['active_provider'] ?? '');
        if (!in_array($provider, self::PROVIDERS, true)) {
            $errors[] = __('A valid provider must be selected.', 'cloud4storage');
        }

        $tier = (string) ($input['storage_tier'] ?? '');
        if (!in_array($tier, self::TIERS, true)) {
            $errors[] = __('A valid storage tier must be selected.', 'cloud4storage');
        }

        switch ($provider) {
            case self::PROVIDER_AWS:
                $region = (string) ($input['aws_region'] ?? '');
                $bucket = (string) ($input['aws_bucket'] ?? '');

                if ($region === '' || preg_match('/^[a-z]{2}(-[a-z0-9]+)+-\d+$/', $region) !== 1) {
                    $errors[] = __('AWS region is required and must look like "us-east-1".', 'cloud4storage');
                }
                if ($bucket === '' || preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/', $bucket) !== 1) {
                    $errors[] = __('AWS bucket name is invalid.', 'cloud4storage');
                }
                break;

            case self::PROVIDER_AZURE:
                $account   = (string) ($input['azure_account_name'] ?? '');
                $container = (string) ($input['azure_container'] ?? '');

                if ($account === '' || preg_match('/^[a-z0-9]{3,24}$/', $account) !== 1) {
                    $errors[] = __('Azure storage account name is invalid.', 'cloud4storage');
                }
                if ($container === '' || preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/', $container) !== 1) {
                    $errors[] = __('Azure container name is invalid.', 'cloud4storage');
                }
                break;

            case self::PROVIDER_GCP:
                $project = (string) ($input['gcp_project_id'] ?? '');
                $bucket  = (string) ($input['gcp_bucket'] ?? '');

                if ($project === '' || preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/', $project) !== 1) {
                    $errors[] = __('GCP project ID is invalid.', 'cloud4storage');
                }
                if ($bucket === '' || preg_match('/^[a-z0-9][a-z0-9._-]{1,61}[a-z0-9]$/', $bucket) !== 1) {
                    $errors[] = __('GCP bucket name is invalid.', 'cloud4storage');
                }
                break;
        }

        return $errors;
    }

    /**
     * Persist a full configuration payload.
     *
     * Secret keys are encrypted at rest before being written.
     *
     * @param array<string, mixed> $input Configuration values.
     *
     * @return bool True on success.
     */
    public static function save(array $input): bool
    {
        global $DB;

        $row = array_intersect_key($input, array_flip(array_keys(self::ENV_MAP)));

        foreach (self::SECRET_KEYS as $secretKey) {
            if (isset($row[$secretKey]) && $row[$secretKey] !== '' && $row[$secretKey] !== null) {
                $row[$secretKey] = self::encrypt((string) $row[$secretKey]);
            }
        }

        $row['date_mod'] = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        $existing = self::getInstance()->getRow();
        if (isset($existing['id']) && (int) $existing['id'] > 0) {
            return (bool) $DB->update(
                self::TABLE,
                $row,
                ['id' => (int) $existing['id']]
            );
        }

        $row['date_creation'] = $row['date_mod'];

        return (bool) $DB->insert(self::TABLE, $row);
    }

    /**
     * Encrypt a value using GLPI's native key store.
     *
     * GLPI 11 stores secrets with the GLPIKey service (the previously
     * documented Toolbox::sodiumEncrypt/sodiumDecrypt helpers do not exist).
     */
    private static function encrypt(string $plain): string
    {
        return (new GLPIKey())->encrypt($plain);
    }

    /**
     * Decrypt a value using GLPI's native key store.
     */
    private static function decrypt(string $cipher): ?string
    {
        return (new GLPIKey())->decrypt($cipher);
    }

    /**
     * Return the resolved row (override values take precedence over the DB).
     *
     * @return array<string, mixed>
     */
    private function getRow(): array
    {
        if ($this->override !== null) {
            return $this->override;
        }

        if ($this->row === null) {
            $this->row = $this->loadConfigRow();
        }

        return $this->row;
    }

    /**
     * Load the single configuration row from the database.
     *
     * @return array<string, mixed>
     */
    private function loadConfigRow(): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'ORDER' => 'id ASC',
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return (array) $row;
        }

        return [];
    }

    /**
     * Read an environment variable for the given key, honouring the
     * provider-specific conventions declared in ENV_MAP.
     *
     * @param string $key Configuration key.
     *
     * @return string|null
     */
    private static function readEnv(string $key): ?string
    {
        if (!array_key_exists($key, self::ENV_MAP)) {
            return null;
        }

        $suffix = self::ENV_MAP[$key];

        // Well-known, non-prefixed variables (e.g. GOOGLE_APPLICATION_CREDENTIALS).
        $varName = str_starts_with($suffix, 'GOOGLE_')
            ? $suffix
            : self::ENV_PREFIX . $suffix;

        $value = getenv($varName);

        return ($value === false || $value === '') ? null : $value;
    }
}
