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

namespace GlpiPlugin\Cloud4Storage;

/**
 * Maps the plugin's abstract storage tiers (hot / cold / ice) to the
 * provider-native storage-class labels.
 */
final class TierMapper
{
    public const TIER_HOT  = 'hot';
    public const TIER_COLD = 'cold';
    public const TIER_ICE  = 'ice';

    public const PROVIDER_AWS   = 'aws';
    public const PROVIDER_AZURE = 'azure';
    public const PROVIDER_GCP   = 'gcp';

    private const MAP = [
        self::PROVIDER_AWS => [
            self::TIER_HOT  => 'STANDARD',
            self::TIER_COLD => 'STANDARD_IA',
            self::TIER_ICE  => 'GLACIER',
        ],
        self::PROVIDER_AZURE => [
            self::TIER_HOT  => 'Hot',
            self::TIER_COLD => 'Cool',
            self::TIER_ICE  => 'Archive',
        ],
        self::PROVIDER_GCP => [
            self::TIER_HOT  => 'STANDARD',
            self::TIER_COLD => 'NEARLINE',
            self::TIER_ICE  => 'ARCHIVE',
        ],
    ];

    /**
     * Resolve a storage tier for the given provider.
     *
     * @param string $provider 'aws', 'azure' or 'gcp'.
     * @param string $tier     'hot', 'cold' or 'ice'.
     *
     * @return string The provider-native storage class label.
     *
     * @throws \InvalidArgumentException On unknown provider or tier.
     */
    public static function resolve(string $provider, string $tier): string
    {
        if (!isset(self::MAP[$provider])) {
            throw new \InvalidArgumentException(
                sprintf('Unknown storage provider "%s"', $provider)
            );
        }

        if (!isset(self::MAP[$provider][$tier])) {
            throw new \InvalidArgumentException(
                sprintf('Unknown storage tier "%s"', $tier)
            );
        }

        return self::MAP[$provider][$tier];
    }

    /**
     * Return every provider/tier combination, useful to feed the frontend.
     *
     * @return array<string, array<string, string>> [provider => [tier => nativeLabel]]
     */
    public static function providerLabels(): array
    {
        return self::MAP;
    }

    /**
     * Return the list of supported tier keys.
     *
     * @return list<string>
     */
    public static function tiers(): array
    {
        return [
            self::TIER_HOT,
            self::TIER_COLD,
            self::TIER_ICE,
        ];
    }

    /**
     * Return the list of supported provider keys.
     *
     * @return list<string>
     */
    public static function providers(): array
    {
        return [
            self::PROVIDER_AWS,
            self::PROVIDER_AZURE,
            self::PROVIDER_GCP,
        ];
    }
}
