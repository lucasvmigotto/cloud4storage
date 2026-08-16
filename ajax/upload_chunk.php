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

require_once dirname(__DIR__, 3) . '/inc/includes.php';

header('Content-Type: application/json');

Session::checkLoginUser();
Session::haveRight('document', CREATE);
Session::checkCSRF($_POST);

try {
    $fileId     = (string) ($_POST['file_id'] ?? '');
    $chunkIndex = (int) ($_POST['chunk_index'] ?? -1);
    $total      = (int) ($_POST['total_chunks'] ?? 0);

    if ($fileId === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $fileId)) {
        throw new \InvalidArgumentException('Cloud for Storage: invalid file_id.');
    }

    if ($chunkIndex < 0 || $total < 1 || $chunkIndex >= $total) {
        throw new \InvalidArgumentException('Cloud for Storage: invalid chunk parameters.');
    }

    $workDir = sys_get_temp_dir() . '/glpi_cs_' . $fileId;
    if (!is_dir($workDir) && !@mkdir($workDir, 0700, true)) {
        throw new \RuntimeException('Cloud for Storage: cannot create temporary directory.');
    }

    // Chunk data may arrive as an uploaded file or as the raw request body.
    if (isset($_FILES['chunk_data']) && is_uploaded_file($_FILES['chunk_data']['tmp_name'])) {
        $chunkPath = $_FILES['chunk_data']['tmp_name'];
    } else {
        $chunkPath = $workDir . '/chunk_' . $chunkIndex . '.part';
        $stream    = fopen('php://input', 'rb');
        $out       = fopen($chunkPath, 'wb');
        if ($stream === false || $out === false) {
            throw new \RuntimeException('Cloud for Storage: cannot open chunk streams.');
        }
        stream_copy_to_stream($stream, $out);
        fclose($stream);
        fclose($out);
    }

    $partPath = $workDir . '/part_' . $chunkIndex;
    if ($chunkPath !== $partPath) {
        if (is_uploaded_file($chunkPath)) {
            move_uploaded_file($chunkPath, $partPath);
        } else {
            rename($chunkPath, $partPath);
        }
    }

    if ($chunkIndex !== $total - 1) {
        echo json_encode([
            'success'     => true,
            'complete'    => false,
            'chunk_index' => $chunkIndex,
        ]);

        return;
    }

    // Final chunk: assemble and upload.
    $finalPath = $workDir . '/complete';
    $out = fopen($finalPath, 'wb');
    if ($out === false) {
        throw new \RuntimeException('Cloud for Storage: cannot create assembled file.');
    }

    for ($i = 0; $i < $total; $i++) {
        $part = $workDir . '/part_' . $i;
        if (!is_file($part)) {
            fclose($out);
            throw new \RuntimeException(sprintf('Cloud for Storage: missing chunk %d.', $i));
        }
        $in = fopen($part, 'rb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        @unlink($part);
    }
    fclose($out);

    $filename = (string) ($_POST['filename'] ?? basename($finalPath));
    $sha1     = sha1_file($finalPath);
    $filesize = filesize($finalPath) ?: 0;

    $itemType = (string) ($_POST['glpi_item_type'] ?? 'Document');
    $itemId   = (int) ($_POST['glpi_item_id'] ?? 0);

    $result = FileManager::uploadAndRecord(
        $finalPath,
        $itemType,
        $itemId,
        $filename,
        $sha1,
        (int) $filesize
    );

    @unlink($finalPath);
    @rmdir($workDir);

    echo json_encode([
        'success'    => true,
        'complete'   => true,
        'object_key' => $result['object_key'],
        'signed_url' => $result['signed_url'],
    ], JSON_UNESCAPED_SLASHES);
} catch (\Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ], JSON_UNESCAPED_SLASHES);
}
