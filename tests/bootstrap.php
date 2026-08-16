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
 * Self-contained test bootstrap.
 *
 * The plugin classes are tested in isolation from a full GLPI installation:
 * the GLPI classes they rely on are stubbed below, and the plugin's Composer
 * autoloader (with its classmap for the inc/ directory) is loaded explicitly.
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

/*
 * -------------------------------------------------------------------------
 * GLPI class stubs
 * -------------------------------------------------------------------------
 */

if (!class_exists('CommonDBTM', false)) {
    class CommonDBTM
    {
        /** @var array<string, mixed> */
        public $fields = [];

        public function getID(): int
        {
            return (int) ($this->fields['id'] ?? 0);
        }
    }
}

if (!class_exists('Toolbox', false)) {
    class Toolbox
    {
        public static function logDebug(): void
        {
            // no-op in tests
        }

        public static function logInfo(): void
        {
            // no-op in tests
        }

        public static function logInFile(string $name, string $text, bool $force = false, bool $output = true): void
        {
            // no-op in tests
        }
    }
}

if (!class_exists('GLPIKey', false)) {
    class GLPIKey
    {
        public function encrypt(string $string, ?string $key = null): string
        {
            return base64_encode($string);
        }

        public function decrypt(?string $string, ?string $key = null): ?string
        {
            if ($string === null) {
                return null;
            }

            $decoded = base64_decode($string, true);

            return $decoded === false ? null : $decoded;
        }
    }
}

if (!class_exists('Session', false)) {
    class Session
    {
        public static function getLoginUserID(): ?int
        {
            return 0;
        }

        public static function checkLoginUser(): void
        {
        }

        public static function haveRight(string $module, int $right): bool
        {
            return true;
        }

        public static function checkRight(string $module, int $right): void
        {
        }

        public static function getNewCSRFToken(bool $standalone = false): string
        {
            return 'test-csrf-token';
        }

        public static function checkCSRF(array $data, bool $preserve_token = false): void
        {
        }
    }
}

if (!class_exists('Plugin', false)) {
    class Plugin
    {
        public static function getWebDir(string $plugin_key = ''): string
        {
            return '';
        }

        public static function registerClass(string $itemtype, array $attrib = []): bool
        {
            return true;
        }

        public static function isPluginActive(string $plugin_key): bool
        {
            return true;
        }
    }
}

if (!class_exists('Document', false)) {
    class Document extends CommonDBTM
    {
    }
}

if (!class_exists('Html', false)) {
    class Html
    {
        public static function includeHeader(...$args): void
        {
        }

        public static function footer(): void
        {
        }
    }
}

/*
 * -------------------------------------------------------------------------
 * Global database stub
 * -------------------------------------------------------------------------
 */

if (!class_exists('FakeDB', false)) {
    class FakeDB
    {
        public function request(array $criteria): iterable
        {
            return [];
        }

        public function insert(string $table, array $params): bool
        {
            return true;
        }

        public function update(string $table, array $params, array $where, array $joins = []): bool
        {
            return true;
        }

        public function delete(string $table, array $where, array $joins = []): bool
        {
            return true;
        }
    }
}

$GLOBALS['DB'] = new FakeDB();

/*
 * -------------------------------------------------------------------------
 * Global function stubs
 * -------------------------------------------------------------------------
 */

if (!function_exists('__')) {
    function __(string $str, string $domain = 'cloud4storage'): string
    {
        return $str;
    }
}
