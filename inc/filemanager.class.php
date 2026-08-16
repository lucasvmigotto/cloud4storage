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
 * Integration façade between GLPI's document lifecycle and the cloud backend.
 *
 * The GLPI hooks call these static methods:
 *  - `item_add` on Document      -> handlePostAddDocument()
 *  - `pre_item_delete` on Document -> handlePreDeleteDocument()
 */
final class FileManager
{
    private const TABLE = 'glpi_plugin_cloud4storage_files';

    /** Regenerate a signed URL when it expires within this many seconds. */
    private const SIGNED_URL_REFRESH_WINDOW = 300;

    /** Default lifetime of the signed URLs produced by the providers (1 hour). */
    private const SIGNED_URL_LIFETIME = 3600;

    /**
     * Called after a Document has been committed: upload the physical file to
     * the cloud, remove the local copy and record the object mapping.
     */
    public static function handlePostAddDocument(\Document $document): void
    {
        $fields   = $document->fields;
        $filepath = $fields['filepath'] ?? null;

        if (!is_string($filepath) || $filepath === '') {
            return;
        }

        $localPath = GLPI_DOC_DIR . '/' . $filepath;
        if (!is_file($localPath)) {
            return;
        }

        $filename = (string) ($fields['filename'] ?? basename($filepath));

        $sha1 = $fields['sha1sum'] ?? null;
        if (!is_string($sha1) || $sha1 === '') {
            $sha1 = sha1_file($localPath);
        }

        $filesize = $fields['filesize'] ?? null;
        if (!is_int($filesize) && !is_string($filesize)) {
            $filesize = filesize($localPath);
        }

        try {
            self::uploadAndRecord(
                $localPath,
                'Document',
                (int) $document->getID(),
                $filename,
                $sha1,
                (int) $filesize
            );

            @unlink($localPath);
        } catch (\Throwable $e) {
            \Toolbox::logDebug(
                sprintf(
                    'Cloud for Storage: upload failed for document %s: %s',
                    (string) $document->getID(),
                    $e->getMessage()
                )
            );
            // The local copy is kept so GLPI can keep serving the file.
        }
    }

    /**
     * Called before a Document row is deleted: remove the cloud object and its
     * mapping record.
     */
    public static function handlePreDeleteDocument(\Document $document): void
    {
        self::purgeMappings('Document', (int) $document->getID());
    }

    /**
     * Knowledge-base attachments are standard Document records in GLPI 11
     * (there is no KnowbaseItemAttachment itemtype), so this simply delegates
     * to the Document handler.
     */
    public static function handlePostAddKbAttachment($item): void
    {
        if ($item instanceof \Document) {
            self::handlePostAddDocument($item);
        }
    }

    /**
     * Knowledge-base attachment deletion delegates to the Document handler.
     */
    public static function handlePreDeleteKbAttachment($item): void
    {
        if ($item instanceof \Document) {
            self::handlePreDeleteDocument($item);
        }
    }

    /**
     * Return a (possibly regenerated) signed download URL for an item.
     *
     * @param string $itemType GLPI itemtype (e.g. 'Document').
     * @param int    $itemId   GLPI item id.
     *
     * @return string|null
     */
    public static function getSignedUrl(string $itemType, int $itemId): ?string
    {
        global $DB;

        $mappings = self::findMappings($itemType, $itemId);
        if ($mappings === []) {
            return null;
        }

        $mapping = $mappings[0];
        $url     = $mapping['signed_url'] ?? null;
        $expiry  = $mapping['signed_url_expiry'] ?? null;

        if (is_string($url) && $url !== '' && $expiry !== null) {
            $expiryTs = strtotime((string) $expiry);
            if ($expiryTs !== false && ($expiryTs - time()) > self::SIGNED_URL_REFRESH_WINDOW) {
                return $url;
            }
        }

        try {
            $provider  = ProviderResolver::get();
            $url       = $provider->download((string) $mapping['object_key']);
            $newExpiry = date('Y-m-d H:i:s', time() + self::SIGNED_URL_LIFETIME);

            $DB->update(
                self::TABLE,
                [
                    'signed_url'        => $url,
                    'signed_url_expiry' => $newExpiry,
                ],
                ['id' => (int) $mapping['id']]
            );

            return $url;
        } catch (\Throwable $e) {
            \Toolbox::logDebug(
                sprintf('Cloud for Storage: failed to refresh signed URL: %s', $e->getMessage())
            );

            return is_string($url) ? $url : null;
        }
    }

    /**
     * Upload a local file to the active provider and record its mapping.
     *
     * This is the shared primitive used by the document lifecycle hooks and
     * the chunked upload relay.
     *
     * @return array{object_key: string, signed_url: string}
     */
    public static function uploadAndRecord(
        string $localPath,
        string $itemType,
        int $itemId,
        string $filename,
        string $sha1,
        int $filesize
    ): array {
        $provider  = ProviderResolver::get();
        $objectKey = self::buildObjectKey($sha1, $filename);
        $signedUrl = $provider->upload($localPath, $objectKey);

        self::recordMapping([
            'glpi_item_type'    => $itemType,
            'glpi_item_id'      => $itemId,
            'object_key'        => $objectKey,
            'provider'          => $provider->key(),
            'storage_tier'      => (string) (\PluginCloud4storageConfig::getInstance()->getConfigValue('storage_tier') ?? TierMapper::TIER_HOT),
            'signed_url'        => $signedUrl,
            'signed_url_expiry' => date('Y-m-d H:i:s', time() + self::SIGNED_URL_LIFETIME),
            'original_sha1'     => $sha1,
            'original_filename' => $filename,
            'filesize_bytes'    => $filesize,
        ]);

        return [
            'object_key' => $objectKey,
            'signed_url' => $signedUrl,
        ];
    }

    /**
     * Find the cloud mapping rows for a given item.
     *
     * @param string $itemType GLPI itemtype.
     * @param int    $itemId   GLPI item id.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function findMappings(string $itemType, int $itemId): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => [
                'glpi_item_type' => $itemType,
                'glpi_item_id'   => $itemId,
            ],
        ]);

        $rows = [];
        foreach ($iterator as $row) {
            $rows[] = (array) $row;
        }

        return $rows;
    }

    /**
     * Build the object key for a stored file.
     *
     * @return string `{path_prefix}/{Y/m/d}/{sha1}/{filename}`
     */
    private static function buildObjectKey(string $sha1, string $filename): string
    {
        $prefix = (string) (\PluginCloud4storageConfig::getInstance()->getConfigValue('path_prefix') ?? '');
        $prefix = trim($prefix, '/');

        $parts = [
            date('Y/m/d'),
            $sha1,
            self::sanitizeFilename($filename),
        ];

        if ($prefix !== '') {
            array_unshift($parts, $prefix);
        }

        return implode('/', $parts);
    }

    /**
     * Neutralise any path separators or control characters in a filename.
     */
    private static function sanitizeFilename(string $filename): string
    {
        $filename = str_replace(['\\', '/'], '_', $filename);
        $filename = (string) preg_replace('/[^\x20-\x7E]/', '_', $filename);

        return $filename !== '' ? $filename : 'file';
    }

    /**
     * Persist a mapping row.
     *
     * @param array<string, mixed> $data
     */
    private static function recordMapping(array $data): void
    {
        global $DB;

        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        $data['date_creation'] = $now;
        $data['date_mod']      = $now;

        $DB->insert(self::TABLE, $data);
    }

    /**
     * Delete the cloud objects and mapping rows for an item.
     */
    private static function purgeMappings(string $itemType, int $itemId): void
    {
        global $DB;

        foreach (self::findMappings($itemType, $itemId) as $mapping) {
            try {
                ProviderResolver::get()->delete((string) $mapping['object_key']);
            } catch (\Throwable $e) {
                \Toolbox::logDebug(
                    sprintf('Cloud for Storage: delete failed for "%s": %s', (string) $mapping['object_key'], $e->getMessage())
                );
            }

            $DB->delete(self::TABLE, ['id' => (int) $mapping['id']]);
        }
    }
}
