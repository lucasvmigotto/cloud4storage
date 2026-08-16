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

use GlpiPlugin\Cloud4Storage\ProviderResolver;

require_once dirname(__DIR__, 3) . '/inc/includes.php';

header('Content-Type: application/json');

Session::checkLoginUser();
Session::checkRight('config', UPDATE);
// Preserve the token so the surrounding config form remains submittable.
Session::checkCSRF($_POST, true);

$provider = strtolower((string) ($_POST['provider'] ?? ''));

try {
    if (!in_array($provider, \PluginCloud4storageConfig::PROVIDERS, true)) {
        throw new \InvalidArgumentException(
            sprintf('Cloud for Storage: unknown provider "%s".', $provider)
        );
    }

    // Build a transient config from the unsaved form values so the connection
    // can be tested before anything is persisted.
    $config = new \PluginCloud4storageConfig(
        \PluginCloud4storageConfig::inputFromPost($_POST)
    );

    $result = ProviderResolver::build($provider, $config)->testConnection();

    echo json_encode($result, JSON_UNESCAPED_SLASHES);
} catch (\Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_SLASHES);
}
