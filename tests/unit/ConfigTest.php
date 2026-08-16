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

use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('GLPI_CLOUD4STORAGE_AWS_REGION');
        putenv('GLPI_CLOUD4STORAGE_AWS_BUCKET');
    }

    public function testGetConfigValueReturnsDatabaseValue(): void
    {
        $config = new PluginCloud4storageConfig([
            'aws_bucket' => 'my-database-bucket',
        ]);

        self::assertSame('my-database-bucket', $config->getConfigValue('aws_bucket'));
    }

    public function testGetConfigValueFallsBackToEnvironment(): void
    {
        putenv('GLPI_CLOUD4STORAGE_AWS_REGION=eu-west-1');

        $config = new PluginCloud4storageConfig([
            'aws_bucket' => 'some-bucket',
        ]);

        self::assertSame('eu-west-1', $config->getConfigValue('aws_region'));
    }

    public function testGetConfigValueReturnsNullWhenAbsent(): void
    {
        $config = new PluginCloud4storageConfig([]);

        self::assertNull($config->getConfigValue('aws_region'));
    }

    public function testGetSecretReturnsPlainOverrideValue(): void
    {
        $config = new PluginCloud4storageConfig([
            'azure_client_secret_encrypted' => 'plain-secret',
        ]);

        self::assertSame('plain-secret', $config->getSecret('azure_client_secret_encrypted'));
    }

    public function testGetActiveProviderDefaultsToAws(): void
    {
        $config = new PluginCloud4storageConfig([]);

        self::assertSame('aws', $config->getActiveProvider());
    }

    public function testGetActiveProviderHonoursConfiguredValue(): void
    {
        $config = new PluginCloud4storageConfig([
            'active_provider' => 'gcp',
        ]);

        self::assertSame('gcp', $config->getActiveProvider());
    }
}
