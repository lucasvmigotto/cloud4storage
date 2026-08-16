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
 * Create the tables used by the Cloud for Storage plugin.
 *
 * This function is meant to be called from the plugin install hook
 * (see GlpiPlugin\Cloud4Storage\Hook::install()).
 *
 * @return bool True on success.
 */
function plugin_cloud4storage_create_tables(): bool
{
    global $DB;

    $config_table = <<<SQL
        CREATE TABLE IF NOT EXISTS `glpi_plugin_cloud4storage_configs` (
          `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `active_provider`    ENUM('aws','azure','gcp') NOT NULL DEFAULT 'aws',
          `aws_region`         VARCHAR(64)  DEFAULT NULL,
          `aws_bucket`         VARCHAR(128) DEFAULT NULL,
          `aws_role_arn`       VARCHAR(256) DEFAULT NULL,
          `azure_account_name` VARCHAR(128) DEFAULT NULL,
          `azure_container`    VARCHAR(128) DEFAULT NULL,
          `azure_tenant_id`    VARCHAR(128) DEFAULT NULL,
          `azure_client_id`    VARCHAR(128) DEFAULT NULL,
          `azure_client_secret_encrypted` TEXT DEFAULT NULL,
          `gcp_project_id`     VARCHAR(128) DEFAULT NULL,
          `gcp_bucket`         VARCHAR(128) DEFAULT NULL,
          `gcp_sa_json_path`   VARCHAR(512) DEFAULT NULL,
          `gcp_sa_json_encrypted` LONGTEXT  DEFAULT NULL,
          `storage_tier`       ENUM('hot','cold','ice') NOT NULL DEFAULT 'hot',
          `path_prefix`        VARCHAR(256) DEFAULT '',
          `date_creation`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          `date_mod`           TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL;

    $files_table = <<<SQL
        CREATE TABLE IF NOT EXISTS `glpi_plugin_cloud4storage_files` (
          `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `glpi_item_type`  VARCHAR(100) NOT NULL,
          `glpi_item_id`    INT UNSIGNED NOT NULL,
          `object_key`      VARCHAR(1024) NOT NULL,
          `provider`        ENUM('aws','azure','gcp') NOT NULL,
          `storage_tier`    ENUM('hot','cold','ice') NOT NULL DEFAULT 'hot',
          `signed_url`      TEXT DEFAULT NULL,
          `signed_url_expiry` TIMESTAMP DEFAULT NULL,
          `original_sha1`   CHAR(40) DEFAULT NULL,
          `original_filename` VARCHAR(512) DEFAULT NULL,
          `filesize_bytes`  BIGINT UNSIGNED DEFAULT NULL,
          `date_creation`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          `date_mod`        TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          INDEX `idx_item` (`glpi_item_type`, `glpi_item_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL;

    $DB->queryOrDie($config_table, 'Cloud for Storage: unable to create config table');
    $DB->queryOrDie($files_table, 'Cloud for Storage: unable to create files table');

    return true;
}
