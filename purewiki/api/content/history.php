<?php
/**
 * PureWiki - Content History API
 *
 * Manages page versioning and restoration. Returns historical versions and handles draft restoration.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once __DIR__ . '/../../core/i18n_pages.php';
require_once __DIR__ . '/../../core/rawhtml.php';

$lang = $_POST['lang'] ?? '';
if (!isValidPageLang($lang)) {
    $response['message'] = 'Invalid language.';
    return;
}

if ($action === 'get_page_history') {
    $path = $_POST['path'] ?? '';
    if (!$path) {
        $response['message'] = 'Path is required.';
        return;
    }

    $safePath = sanitizeRelativePath($path);
    $targetDir = $safePath ? realpath($pagesDir . '/' . $safePath) : $pagesDir;

    if ($targetDir && isPathInDir($targetDir, $pagesDir) && is_dir($targetDir)) {
        $historyDir = $targetDir . '/_history';
        $versions = [];

        if (is_dir($historyDir)) {
            $globPattern = $historyDir . '/page.' . ($lang ? $lang . '.' : '') . '*.json';
            $files = glob($globPattern);
            
            $regex = '/^page\.' . ($lang ? preg_quote($lang) . '\.' : '') . '(\d{14})\.json$/';
            
            foreach ($files as $file) {
                $basename = basename($file);
                if (preg_match($regex, $basename, $m)) {
                    $dt = DateTime::createFromFormat('YmdHis', $m[1]);
                    if ($dt) {
                        $author = '';
                        if (file_exists($file)) {
                            $historyData = readJson($file, null);
                            if ($historyData) {
                                $author = $historyData['LastEditor'] ?? ($historyData['Author'] ?? '');
                            }
                        }

                        $versions[] = [
                            'file' => $basename,
                            'date' => $dt->format('d.m.Y'),
                            'time' => $dt->format('H:i'),
                            'timestamp' => (int)$dt->format('U'),
                            'author' => $author
                        ];
                    }
                }
            }
            usort($versions, fn($a, $b) => $b['timestamp'] - $a['timestamp']);
        }

        $response['success'] = true;
        $response['data'] = $versions;
    } else {
        $response['message'] = 'Page does not exist.';
    }

} else if ($action === 'restore_page_version') {
    $path = $_POST['path'] ?? '';
    $file = $_POST['file'] ?? '';

    if (!$path || !$file) {
        $response['message'] = 'Path and file are required.';
        return;
    }

    $safePath = sanitizeRelativePath($path);
    $targetDir = $safePath ? realpath($pagesDir . '/' . $safePath) : $pagesDir;
    $safeFile = basename($file);

    if ($targetDir && isPathInDir($targetDir, $pagesDir) && is_dir($targetDir)) {
        $historyFile = $targetDir . '/_history/' . $safeFile;
        $regex = '/^page\.' . ($lang ? preg_quote($lang) . '\.' : '') . '\d{14}\.json$/';

        if (file_exists($historyFile) && preg_match($regex, $safeFile)) {
            $draftPath = $targetDir . '/' . getPageFilename($lang, true);
            $publishPath = $targetDir . '/' . getPageFilename($lang, false);

            $historyBlocks = readJson($historyFile, [])['blocks'] ?? [];
            if (!canSaveRawHtml(is_array($historyBlocks) ? $historyBlocks : [], [$draftPath, $publishPath])) {
                $response['message'] = __('editor.raw_not_allowed');
                return;
            }

            if (copy($historyFile, $draftPath)) {
                $response['success'] = true;
                $response['message'] = 'Version restored as draft.';
                logActivity('page_restore', 'page', '/' . $safePath, ['version_file' => $safeFile]);
            } else {
                $response['message'] = 'Failed to restore version.';
            }
        } else {
            $response['message'] = 'History file not found or invalid.';
        }
    } else {
        $response['message'] = 'Page does not exist.';
    }
} else if ($action === 'compare_page_version') {
    $path = $_POST['path'] ?? '';
    $file = $_POST['file'] ?? '';

    if (!$path || !$file) {
        $response['message'] = 'Path and file are required.';
        return;
    }

    $safePath = sanitizeRelativePath($path);
    $targetDir = $safePath ? realpath($pagesDir . '/' . $safePath) : $pagesDir;
    $safeFile = basename($file);

    if ($targetDir && isPathInDir($targetDir, $pagesDir) && is_dir($targetDir)) {
        $historyFile = $targetDir . '/_history/' . $safeFile;
        $regex = '/^page\.' . ($lang ? preg_quote($lang) . '\.' : '') . '\d{14}\.json$/';

        if (file_exists($historyFile) && preg_match($regex, $safeFile)) {
            require_once __DIR__ . '/../../core/diff.php';

            $liveFile = $targetDir . '/' . getPageFilename($lang, false);

            $oldData = readJson($historyFile, null);
            $newData = file_exists($liveFile) ? readJson($liveFile, null) : null;

            $oldBlocks = $oldData['blocks'] ?? [];
            $newBlocks = $newData['blocks'] ?? [];

            $oldLines = blocksToTextLines($oldBlocks);
            $newLines = blocksToTextLines($newBlocks);

            $diff = calculateDiff($oldLines, $newLines);

            $response['success'] = true;
            $response['data'] = $diff;
        } else {
            $response['message'] = 'History file not found or invalid.';
        }
    } else {
        $response['message'] = 'Page does not exist.';
    }
}

