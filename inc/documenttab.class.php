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

use GlpiPlugin\Cloud4Storage\FileManager;

/**
 * "Cloud Storage" tab injected on the Document form.
 *
 * Note on the class name: GLPI's plugin autoloader (isPluginItemType()) parses
 * class names of the form `Plugin<ucfirst(key)><Name>`. For the plugin key
 * `cloud4storage`, the resolvable name is `PluginCloud4storageDocumentTab`.
 */
class PluginCloud4storageDocumentTab extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Cloud Storage', 'cloud4storage');
    }

    /**
     * @param CommonGLPI $item
     * @param int        $withtemplate
     *
     * @return array<int, string>
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Document) {
            return '';
        }

        if (FileManager::findMappings('Document', (int) $item->getID()) === []) {
            return '';
        }

        return [1 => self::getTypeName()];
    }

    /**
     * @param CommonGLPI $item
     * @param int        $tabnum
     * @param int        $withtemplate
     *
     * @return bool
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Document) {
            return false;
        }

        $mappings = FileManager::findMappings('Document', (int) $item->getID());
        if ($mappings === []) {
            echo '<p class="text-muted">' . __('This document is stored locally.', 'cloud4storage') . '</p>';

            return true;
        }

        $mapping   = $mappings[0];
        $signedUrl = FileManager::getSignedUrl('Document', (int) $item->getID());

        echo '<div class="cs-storage-info">';
        echo '<div class="mb-2">';
        echo '<span class="badge bg-info">' . htmlescape((string) ($mapping['provider'] ?? '')) . '</span> ';
        echo '<span class="badge bg-secondary">' . htmlescape((string) ($mapping['storage_tier'] ?? '')) . '</span>';
        echo '</div>';

        echo '<table class="tab_cadre_fixe">';
        echo '<tr><th>' . __('Object key', 'cloud4storage') . '</th>';
        echo '<td><code>' . htmlescape((string) ($mapping['object_key'] ?? '')) . '</code></td></tr>';

        echo '<tr><th>' . __('Original filename', 'cloud4storage') . '</th>';
        echo '<td>' . htmlescape((string) ($mapping['original_filename'] ?? '')) . '</td></tr>';

        echo '<tr><th>' . __('SHA1 checksum', 'cloud4storage') . '</th>';
        echo '<td><code>' . htmlescape((string) ($mapping['original_sha1'] ?? '')) . '</code></td></tr>';

        echo '<tr><th>' . __('Size', 'cloud4storage') . '</th>';
        echo '<td>' . htmlescape((string) ($mapping['filesize_bytes'] ?? '')) . ' ' . __('bytes', 'cloud4storage') . '</td></tr>';
        echo '</table>';

        if ($signedUrl !== null) {
            echo '<div class="mt-3">';
            echo '<a class="btn btn-primary" href="' . htmlescape($signedUrl) . '" target="_blank" rel="noopener">';
            echo '<i class="fas fa-download"></i> ' . __('Download', 'cloud4storage');
            echo '</a>';
            echo '</div>';
        }

        echo '</div>';

        return true;
    }
}
