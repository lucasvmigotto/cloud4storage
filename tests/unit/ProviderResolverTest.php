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

use GlpiPlugin\Cloud4Storage\Provider\AbstractProvider;
use GlpiPlugin\Cloud4Storage\Provider\AwsProvider;
use GlpiPlugin\Cloud4Storage\Provider\AzureProvider;
use GlpiPlugin\Cloud4Storage\Provider\GcpProvider;
use GlpiPlugin\Cloud4Storage\ProviderResolver;
use PHPUnit\Framework\TestCase;

final class ProviderResolverTest extends TestCase
{
    protected function tearDown(): void
    {
        ProviderResolver::reset();
    }

    public function testBuildReturnsAwsProvider(): void
    {
        self::assertInstanceOf(AwsProvider::class, ProviderResolver::build('aws'));
    }

    public function testBuildReturnsAzureProvider(): void
    {
        self::assertInstanceOf(AzureProvider::class, ProviderResolver::build('azure'));
    }

    public function testBuildReturnsGcpProvider(): void
    {
        self::assertInstanceOf(GcpProvider::class, ProviderResolver::build('gcp'));
    }

    public function testBuildUnknownProviderThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProviderResolver::build('dropbox');
    }

    public function testGetReturnsCachedInstance(): void
    {
        $fake = $this->createMock(AbstractProvider::class);

        $reflection = new \ReflectionProperty(ProviderResolver::class, 'instance');
        $reflection->setAccessible(true);
        $reflection->setValue(null, $fake);

        self::assertSame($fake, ProviderResolver::get());
    }

    public function testResetClearsCache(): void
    {
        $fake = $this->createMock(AbstractProvider::class);

        $reflection = new \ReflectionProperty(ProviderResolver::class, 'instance');
        $reflection->setAccessible(true);
        $reflection->setValue(null, $fake);

        ProviderResolver::reset();

        self::assertNull($reflection->getValue());
    }
}
