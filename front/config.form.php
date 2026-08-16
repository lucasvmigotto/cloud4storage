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

require_once dirname(__DIR__, 3) . '/inc/includes.php';

// Restrict access to profiles allowed to update the GLPI configuration.
Session::checkRight('config', UPDATE);

$config = \PluginCloud4storageConfig::getInstance()->getConfig();
$active = (string) ($config['active_provider'] ?? \PluginCloud4storageConfig::PROVIDER_AWS);
$tier   = (string) ($config['storage_tier'] ?? \PluginCloud4storageConfig::TIER_HOT);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Session::checkCSRF($_POST);

    $input  = \PluginCloud4storageConfig::inputFromPost($_POST);
    $errors = \PluginCloud4storageConfig::validate($input);

    if ($errors === []) {
        \PluginCloud4storageConfig::save($input);
        \GlpiPlugin\Cloud4Storage\ProviderResolver::reset();

        Session::addMessageAfterRedirect(
            __('Configuration saved.', 'cloud4storage'),
            false,
            INFO
        );

        Html::redirect($_SERVER['PHP_SELF'] ?? PLUGIN_CLOUD4STORAGE_WEBDIR . '/front/config.form.php');
    }

    // Preserve the submitted values for redisplay.
    $active = (string) ($input['active_provider'] ?? $active);
    $tier   = (string) ($input['storage_tier'] ?? $tier);
    foreach (array_keys($input) as $key) {
        $config[$key] = $input[$key];
    }
}

$logo = static fn (string $provider): string =>
    PLUGIN_CLOUD4STORAGE_WEBDIR . '/pics/providers/' . $provider . '.svg';

$providers = [
    'aws' => [
        'label' => 'Amazon S3',
        'logo'  => $logo('aws'),
    ],
    'azure' => [
        'label' => 'Azure Blob Storage',
        'logo'  => $logo('azure'),
    ],
    'gcp' => [
        'label' => 'Google Cloud Storage',
        'logo'  => $logo('gcp'),
    ],
];

Html::includeHeader(
    __('Cloud for Storage — Configuration', 'cloud4storage'),
    ''
);

echo '<link rel="stylesheet" href="' . PLUGIN_CLOUD4STORAGE_WEBDIR . '/css/cloud4storage.css">';

echo '<div class="cs-config container-fluid">';

foreach ($errors as $error) {
    echo '<div class="alert alert-danger">' . htmlescape($error) . '</div>';
}

echo '<form method="post" action="' . htmlescape($_SERVER['PHP_SELF'] ?? '') . '" class="cs-config-form">';

echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);

// --- Provider selection cards -------------------------------------------
echo '<fieldset class="cs-provider-fieldset mb-4">';
echo '<legend class="cs-fieldset-legend">' . __('Storage provider', 'cloud4storage') . '</legend>';
echo '<div class="cs-provider-grid">';

foreach ($providers as $key => $meta) {
    $checked = $key === $active ? 'checked' : '';
    $activeClass = $key === $active ? 'cs-provider-card--active' : '';

    echo '<label class="cs-provider-card ' . $activeClass . '" data-provider-card="' . $key . '">';
    echo '<input type="radio" name="active_provider" value="' . $key . '" ' . $checked . ' class="cs-provider-radio">';
    echo '<img src="' . htmlescape($meta['logo']) . '" alt="" class="cs-provider-logo">';
    echo '<span class="cs-provider-name">' . htmlescape($meta['label']) . '</span>';
    echo '</label>';
}

echo '</div>';
echo '</fieldset>';

// --- Provider credential sections ----------------------------------------
foreach ($providers as $key => $meta) {
    $hidden = $key === $active ? '' : 'cs-hidden';

    echo '<div class="cs-provider-section ' . $hidden . '" data-provider="' . $key . '">';
    echo '<h2 class="cs-section-title">' . htmlescape($meta['label']) . '</h2>';

    if ($key === 'aws') {
        echo cs_text_field('aws_region', __('Region', 'cloud4storage'), (string) ($config['aws_region'] ?? ''), 'e.g. eu-west-1');
        echo cs_text_field('aws_bucket', __('Bucket', 'cloud4storage'), (string) ($config['aws_bucket'] ?? ''), 'my-documents-bucket');
        echo cs_text_field('aws_role_arn', __('IAM Role ARN (optional)', 'cloud4storage'), (string) ($config['aws_role_arn'] ?? ''), 'arn:aws:iam::123456789012:role/glpi-storage');
        echo '<p class="text-muted">' . __('Authentication uses the standard AWS credential chain (instance profile, ECS task role or environment).', 'cloud4storage') . '</p>';
    } elseif ($key === 'azure') {
        echo cs_text_field('azure_account_name', __('Storage account name', 'cloud4storage'), (string) ($config['azure_account_name'] ?? ''), 'mystorageaccount');
        echo cs_text_field('azure_container', __('Container', 'cloud4storage'), (string) ($config['azure_container'] ?? ''), 'documents');
        echo cs_text_field('azure_tenant_id', __('Tenant ID', 'cloud4storage'), (string) ($config['azure_tenant_id'] ?? ''), '00000000-0000-0000-0000-000000000000');
        echo cs_text_field('azure_client_id', __('Client ID', 'cloud4storage'), (string) ($config['azure_client_id'] ?? ''), '00000000-0000-0000-0000-000000000000');
        echo cs_secret_field('azure_client_secret', __('Client secret', 'cloud4storage'));
        echo '<p class="text-muted">' . __('Uses an Entra ID (Azure AD) app registration. The "Storage Blob Data Delegator" role is required for signed URLs.', 'cloud4storage') . '</p>';
    } else {
        echo cs_text_field('gcp_project_id', __('Project ID', 'cloud4storage'), (string) ($config['gcp_project_id'] ?? ''), 'my-project');
        echo cs_text_field('gcp_bucket', __('Bucket', 'cloud4storage'), (string) ($config['gcp_bucket'] ?? ''), 'my-documents-bucket');
        echo cs_text_field('gcp_sa_json_path', __('Service account JSON path (optional)', 'cloud4storage'), (string) ($config['gcp_sa_json_path'] ?? ''), '/etc/glpi/gcp-sa.json');
        echo '<div class="mb-3">';
        echo '<label class="form-label">' . __('Service account JSON (inline, optional)', 'cloud4storage') . '</label>';
        echo '<textarea class="form-control" name="gcp_sa_json" rows="6" placeholder=\'{...}\'></textarea>';
        echo '</div>';
        echo '<p class="text-muted">' . __('Leave the JSON path empty to use Application Default Credentials.', 'cloud4storage') . '</p>';
    }

    echo '<div class="d-flex align-items-center gap-3 mb-3">';
    echo '<button type="button" class="btn btn-outline-secondary cs-test-btn" data-provider="' . $key . '">';
    echo __('Test connection', 'cloud4storage');
    echo '</button>';
    echo '<span class="cs-status" data-status="' . $key . '"></span>';
    echo '</div>';

    echo '</div>';
}

// --- Storage tier selector -------------------------------------------------
echo '<fieldset class="cs-tier-fieldset mb-4">';
echo '<legend class="cs-fieldset-legend">' . __('Storage tier', 'cloud4storage') . '</legend>';

$tierMeta = [
    'hot'  => ['icon' => '&#128293;', 'label' => __('Hot', 'cloud4storage'),  'desc' => __('Frequently accessed data, lowest access latency, highest cost.', 'cloud4storage')],
    'cold' => ['icon' => '&#129398;', 'label' => __('Cold', 'cloud4storage'), 'desc' => __('Infrequently accessed data with lower storage cost.', 'cloud4storage')],
    'ice'  => ['icon' => '&#10052;',  'label' => __('Ice', 'cloud4storage'),  'desc' => __('Long-term archival data, lowest cost, slow retrieval.', 'cloud4storage')],
];

echo '<div class="cs-tier-grid">';
foreach ($tierMeta as $tierKey => $meta) {
    $tierActive = $tierKey === $tier ? 'cs-tier-btn--active' : '';

    echo '<button type="button" class="cs-tier-btn ' . $tierActive . '" data-tier="' . $tierKey . '">';
    echo '<span class="cs-tier-icon">' . $meta['icon'] . '</span>';
    echo '<span class="cs-tier-label">' . htmlescape($meta['label']) . '</span>';
    echo '<span class="cs-tier-desc">' . htmlescape($meta['desc']) . '</span>';
    echo '<span class="cs-tier-native" data-tier-native></span>';
    echo '</button>';
}
echo '</div>';

echo Html::hidden('storage_tier', ['value' => $tier, 'id' => 'cs-storage-tier-input']);
echo '</fieldset>';

// --- Common options ----------------------------------------------------------
echo '<fieldset class="mb-4">';
echo '<legend class="cs-fieldset-legend">' . __('Options', 'cloud4storage') . '</legend>';
echo cs_text_field('path_prefix', __('Object key prefix (optional)', 'cloud4storage'), (string) ($config['path_prefix'] ?? ''), 'glpi/production');
echo '</fieldset>';

echo '<button type="submit" class="btn btn-primary">' . __('Save', 'cloud4storage') . '</button>';
echo '</form>';
echo '</div>';

// Inject tier mapping data for the frontend tier selector.
echo '<script>window.__CLOUD4STORAGE_CONFIG__ = ' . json_encode([
    'tiers'           => TierMapper::providerLabels(),
    'active_provider' => $active,
    'storage_tier'    => $tier,
    'base_url'        => PLUGIN_CLOUD4STORAGE_WEBDIR,
], JSON_UNESCAPED_SLASHES) . ';</script>';

echo '<script src="' . PLUGIN_CLOUD4STORAGE_WEBDIR . '/js/cloud4storage.min.js"></script>';

Html::footer();

/**
 * Render a text input field with a label.
 */
function cs_text_field(string $name, string $label, string $value, string $placeholder): string
{
    return '<div class="mb-3">'
        . '<label class="form-label" for="cs-' . $name . '">' . htmlescape($label) . '</label>'
        . '<input type="text" class="form-control" id="cs-' . $name . '" name="' . $name . '" value="' . htmlescape($value) . '" placeholder="' . htmlescape($placeholder) . '">'
        . '</div>';
}

/**
 * Render a password input field (never echoed back).
 */
function cs_secret_field(string $name, string $label): string
{
    return '<div class="mb-3">'
        . '<label class="form-label" for="cs-' . $name . '">' . htmlescape($label) . '</label>'
        . '<input type="password" class="form-control" id="cs-' . $name . '" name="' . $name . '" autocomplete="new-password">'
        . '<div class="form-text">' . __('Leave empty to keep the current value.', 'cloud4storage') . '</div>'
        . '</div>';
}
