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

/**
 * Drop the tables used by the Cloud for Storage plugin.
 *
 * This function is meant to be called from the plugin uninstall hook
 * (see GlpiPlugin\Cloud4Storage\Hook::uninstall()).
 *
 * @return bool True on success.
 */
function plugin_cloud4storage_drop_tables(): bool
{
    global $DB;

    $DB->queryOrDie('DROP TABLE IF EXISTS `glpi_plugin_cloud4storage_files`');
    $DB->queryOrDie('DROP TABLE IF EXISTS `glpi_plugin_cloud4storage_configs`');

    return true;
}
