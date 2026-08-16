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

use GlpiPlugin\Cloud4Storage\TierMapper;
use PHPUnit\Framework\TestCase;

final class TierMapperTest extends TestCase
{
    /**
     * All 9 combinations (3 providers × 3 tiers).
     *
     * @return array<string, array{string, string, string}>
     */
    public static function combinations(): array
    {
        return [
            'aws-hot'   => ['aws', 'hot', 'STANDARD'],
            'aws-cold'  => ['aws', 'cold', 'STANDARD_IA'],
            'aws-ice'   => ['aws', 'ice', 'GLACIER'],
            'azure-hot' => ['azure', 'hot', 'Hot'],
            'azure-cold' => ['azure', 'cold', 'Cool'],
            'azure-ice' => ['azure', 'ice', 'Archive'],
            'gcp-hot'   => ['gcp', 'hot', 'STANDARD'],
            'gcp-cold'  => ['gcp', 'cold', 'NEARLINE'],
            'gcp-ice'   => ['gcp', 'ice', 'ARCHIVE'],
        ];
    }

    /**
     * @dataProvider combinations
     */
    public function testResolve(string $provider, string $tier, string $expected): void
    {
        self::assertSame($expected, TierMapper::resolve($provider, $tier));
    }

    public function testUnknownProviderThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TierMapper::resolve('foo', 'hot');
    }

    public function testUnknownTierThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TierMapper::resolve('aws', 'warm');
    }

    public function testProviderLabelsStructure(): void
    {
        $labels = TierMapper::providerLabels();

        self::assertSame(['aws', 'azure', 'gcp'], array_keys($labels));
        self::assertSame(['hot', 'cold', 'ice'], array_keys($labels['aws']));
    }
}
