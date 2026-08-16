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

/**
 * Static entry points invoked from hook.php and setup.php.
 */
final class Hook
{
    /**
     * Plugin install: create the database tables.
     */
    public static function install(): bool
    {
        require_once dirname(__DIR__) . '/install/install.php';

        return plugin_cloud4storage_create_tables();
    }

    /**
     * Plugin uninstall: drop the database tables.
     */
    public static function uninstall(): bool
    {
        require_once dirname(__DIR__) . '/install/uninstall.php';

        return plugin_cloud4storage_drop_tables();
    }

    /**
     * Called after a Document is added (GLPI `item_add` hook).
     */
    public static function postAddDocument(\Document $document): void
    {
        FileManager::handlePostAddDocument($document);
    }

    /**
     * Called before a Document is deleted (GLPI `pre_item_delete` hook).
     */
    public static function preDeleteDocument(\Document $document): void
    {
        FileManager::handlePreDeleteDocument($document);
    }

    /**
     * Called after a knowledge-base attachment is added.
     */
    public static function postAddKbAttachment($item): void
    {
        FileManager::handlePostAddKbAttachment($item);
    }

    /**
     * Called before a knowledge-base attachment is deleted.
     */
    public static function preDeleteKbAttachment($item): void
    {
        FileManager::handlePreDeleteKbAttachment($item);
    }

    /**
     * GLPI `pre_show_tab` hook: enrich the tab options with cloud metadata.
     *
     * @param array{item: mixed, options: array<string, mixed>} $params
     */
    public static function preShowTab(array $params): void
    {
        $item = $params['item'] ?? null;

        if (!$item instanceof \Document) {
            return;
        }

        $mappings = FileManager::findMappings('Document', (int) $item->getID());

        if ($mappings !== []) {
            $params['options']['cloud4storage_mapping'] = $mappings[0];
            $params['options']['cloud4storage_signed_url'] = FileManager::getSignedUrl(
                'Document',
                (int) $item->getID()
            );
        }
    }
}
