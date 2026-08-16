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
 * Migration stubs for future schema changes.
 *
 * Kept for parity with the install/uninstall files and to give a stable
 * entry point for DB upgrades between plugin releases.
 *
 * @param string $current_version Version the plugin is being updated from.
 *
 * @return bool True on success.
 */
function plugin_cloud4storage_update(string $current_version = ''): bool
{
    // No migrations required yet. Placeholders for future releases.
    // Example:
    // if (version_compare($current_version, '1.1.0', '<')) {
    //     global $DB;
    //     $DB->queryOrDie('ALTER TABLE ...');
    // }
    return true;
}
