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

namespace GlpiPlugin\Cloud4Storage;

use GlpiPlugin\Cloud4Storage\Provider\AbstractProvider;
use GlpiPlugin\Cloud4Storage\Provider\AwsProvider;
use GlpiPlugin\Cloud4Storage\Provider\AzureProvider;
use GlpiPlugin\Cloud4Storage\Provider\GcpProvider;

/**
 * Factory and singleton accessor for the active storage provider.
 */
final class ProviderResolver
{
    private static ?AbstractProvider $instance = null;

    /**
     * Return the configured, authenticated provider instance.
     *
     * @return AbstractProvider
     */
    public static function get(): AbstractProvider
    {
        if (self::$instance === null) {
            self::$instance = self::build(
                \PluginCloud4storageConfig::getInstance()->getActiveProvider()
            );
            self::$instance->authenticate();
        }

        return self::$instance;
    }

    /**
     * Build (without authenticating) a provider instance for the given key.
     *
     * Useful for testing credentials with the "Test connection" action.
     *
     * @param string                       $provider 'aws', 'azure' or 'gcp'.
     * @param \PluginCloud4storageConfig|null $config   Optional transient config.
     *
     * @return AbstractProvider
     *
     * @throws \InvalidArgumentException On unknown provider.
     */
    public static function build(string $provider, ?\PluginCloud4storageConfig $config = null): AbstractProvider
    {
        $config = $config ?? \PluginCloud4storageConfig::getInstance();

        return match ($provider) {
            'aws'   => new AwsProvider($config),
            'azure' => new AzureProvider($config),
            'gcp'   => new GcpProvider($config),
            default => throw new \InvalidArgumentException(
                sprintf('Cloud for Storage: unknown provider "%s".', $provider)
            ),
        };
    }

    /**
     * Reset the cached instance (used by tests and after configuration changes).
     */
    public static function reset(): void
    {
        self::$instance = null;
    }
}
