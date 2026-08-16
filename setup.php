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

if (!defined('PLUGIN_CLOUD4STORAGE_VERSION')) {
    define('PLUGIN_CLOUD4STORAGE_VERSION', '1.0.0');
}

if (!defined('PLUGIN_CLOUD4STORAGE_MIN_GLPI')) {
    define('PLUGIN_CLOUD4STORAGE_MIN_GLPI', '11.0.0');
}

if (!defined('PLUGIN_CLOUD4STORAGE_MAX_GLPI')) {
    define('PLUGIN_CLOUD4STORAGE_MAX_GLPI', '11.99.99');
}

if (!defined('PLUGIN_CLOUD4STORAGE_DIR')) {
    define('PLUGIN_CLOUD4STORAGE_DIR', __DIR__);
}

if (!defined('PLUGIN_CLOUD4STORAGE_WEBDIR')) {
    define('PLUGIN_CLOUD4STORAGE_WEBDIR', Plugin::getWebDir('cloud4storage'));
}

// GLPI does not automatically register a plugin's Composer autoloader, so the
// bundled vendor/autoload.php is loaded explicitly. The vendor directory ships
// inside the release archive, making the plugin usable without internet access.
if (is_file(PLUGIN_CLOUD4STORAGE_DIR . '/vendor/autoload.php')) {
    require_once PLUGIN_CLOUD4STORAGE_DIR . '/vendor/autoload.php';
}

/**
 * Initialise the plugin hooks.
 * REQUIRED
 */
function plugin_init_cloud4storage(): void
{
    global $PLUGIN_HOOKS;

    // Register the plugin configuration page and mark it CSRF compliant.
    $PLUGIN_HOOKS['config_page']['cloud4storage']      = 'front/config.form.php';
    $PLUGIN_HOOKS['csrf_compliant']['cloud4storage']   = true;

    // Inject the "Cloud Storage" tab on the Document form.
    Plugin::registerClass(PluginCloud4storageDocumentTab::class, ['addtabon' => 'Document']);

    // Intercept the document lifecycle.
    $PLUGIN_HOOKS['item_add']['cloud4storage']['Document'] =
        [GlpiPlugin\Cloud4Storage\Hook::class, 'postAddDocument'];
    $PLUGIN_HOOKS['pre_item_delete']['cloud4storage']['Document'] =
        [GlpiPlugin\Cloud4Storage\Hook::class, 'preDeleteDocument'];

    // Knowledge-base attachments are standard Document records in GLPI 11
    // (there is no KnowbaseItemAttachment itemtype). The hooks below are
    // registered defensively and remain inert if the itemtype is absent.
    $PLUGIN_HOOKS['item_add']['cloud4storage']['KnowbaseItemAttachment'] =
        [GlpiPlugin\Cloud4Storage\Hook::class, 'postAddKbAttachment'];
    $PLUGIN_HOOKS['pre_item_delete']['cloud4storage']['KnowbaseItemAttachment'] =
        [GlpiPlugin\Cloud4Storage\Hook::class, 'preDeleteKbAttachment'];

    // Enrich the Document form tabs with cloud-storage metadata.
    $PLUGIN_HOOKS['pre_show_tab']['cloud4storage'] =
        [GlpiPlugin\Cloud4Storage\Hook::class, 'preShowTab'];
}

/**
 * Return the plugin name and version information.
 * REQUIRED
 *
 * @return array{
 *      name: string,
 *      version: string,
 *      author: string,
 *      license: string,
 *      homepage: string,
 *      requirements: array{
 *          glpi: array{min: string, max: string}
 *      }
 * }
 */
function plugin_version_cloud4storage(): array
{
    return [
        'name'         => 'Cloud for Storage',
        'version'      => PLUGIN_CLOUD4STORAGE_VERSION,
        'author'       => '__AUTHOR__',
        'license'      => 'GPL-2.0-or-later',
        'homepage'     => 'https://github.com/pluginsGLPI/cloud4storage',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_CLOUD4STORAGE_MIN_GLPI,
                'max' => PLUGIN_CLOUD4STORAGE_MAX_GLPI,
            ],
        ],
    ];
}

/**
 * Check the plugin pre-requisites before installation.
 * OPTIONAL
 *
 * @return bool True when the pre-requisites are met.
 */
function plugin_cloud4storage_check_prerequisites(): bool
{
    if (PHP_VERSION_ID < 80100) {
        return false;
    }

    foreach (['json', 'openssl', 'sodium'] as $extension) {
        if (!extension_loaded($extension)) {
            return false;
        }
    }

    if (!is_file(PLUGIN_CLOUD4STORAGE_DIR . '/vendor/autoload.php')) {
        return false;
    }

    return true;
}

/**
 * Check whether the plugin is configured.
 * OPTIONAL
 *
 * @param bool $verbose Whether to display a message on failure.
 *
 * @return bool True when the plugin is configured.
 */
function plugin_cloud4storage_check_config(bool $verbose = false): bool
{
    $configured = \PluginCloud4storageConfig::getInstance()->getConfigValue('active_provider') !== null;

    if (!$configured && $verbose) {
        echo __('Cloud for Storage is not configured yet. Select a provider and set its credentials.', 'cloud4storage');
    }

    return $configured;
}
