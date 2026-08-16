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

use GlpiPlugin\Cloud4Storage\TierMapper;

/**
 * Common contract shared by all cloud storage providers.
 */
abstract class AbstractProvider
{
    /** @var \PluginCloud4storageConfig */
    protected $config;

    /** Provider key ('aws', 'azure' or 'gcp'). */
    protected string $providerKey;

    /** Native storage-class label resolved from the configured tier. */
    protected string $nativeTier;

    /**
     * @param \PluginCloud4storageConfig $config Configuration store.
     */
    public function __construct(\PluginCloud4storageConfig $config)
    {
        $this->config      = $config;
        $this->providerKey = static::key();
        $this->nativeTier  = TierMapper::resolve(
            $this->providerKey,
            (string) ($config->getConfigValue('storage_tier') ?? TierMapper::TIER_HOT)
        );
    }

    /**
     * Static provider identifier used in configuration and persistence.
     */
    abstract public static function key(): string;

    /**
     * Establish the provider client and validate credentials.
     *
     * @return static
     *
     * @throws \RuntimeException When authentication cannot be completed.
     */
    abstract public function authenticate(): static;

    /**
     * Upload a local file to the configured storage backend.
     *
     * @param string $localPath Absolute path of the local file.
     * @param string $objectKey Destination object key.
     *
     * @return string Public or signed URL of the uploaded object.
     */
    abstract public function upload(string $localPath, string $objectKey): string;

    /**
     * Return a fresh signed URL for the given object.
     *
     * @param string $objectKey Object key.
     *
     * @return string Signed URL.
     */
    abstract public function download(string $objectKey): string;

    /**
     * Delete the given object.
     *
     * @param string $objectKey Object key.
     *
     * @return bool True on success.
     */
    abstract public function delete(string $objectKey): bool;

    /**
     * Test whether the given object exists.
     *
     * @param string $objectKey Object key.
     *
     * @return bool
     */
    abstract public function exists(string $objectKey): bool;

    /**
     * Validate the configured credentials and connectivity.
     *
     * @return array{success: bool, message: string}
     */
    abstract public function testConnection(): array;

    /**
     * Change the storage class of an already-uploaded object.
     *
     * @param string $objectKey Object key.
     * @param string $tier      Abstract tier ('hot', 'cold' or 'ice').
     *
     * @return bool
     */
    abstract public function setObjectTier(string $objectKey, string $tier): bool;

    /**
     * Resolve the native storage-class label for the given abstract tier.
     */
    protected function resolveTier(string $tier): string
    {
        return TierMapper::resolve($this->providerKey, $tier);
    }
}
