<?php
/**
 * PureWiki - Page Settings
 *
 * Manages metadata and configuration for specific pages
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once __DIR__ . '/../../core/pagesettings.php';
require_once __DIR__ . '/../../core/i18n_pages.php';

$path     = $_POST['path'] ?? '';
$lang     = $_POST['lang'] ?? '';

if (!isValidPageLang($lang)) {
    $response['message'] = 'Invalid language.';
    return;
}

$safePath = sanitizeRelativePath($path);
$isVirtual = str_starts_with($safePath, '_virtual/');

$targetDir = $safePath ? ($pagesDir . '/' . $safePath) : $pagesDir;

// Security check: ensure target is within pagesDir
if (!isPathInDir($targetDir, $pagesDir)) {
    $response['message'] = 'Target out of bounds.';
    return;
}

if ($targetDir) {
    $publishPath = $targetDir . '/' . getPageFilename($lang, false);
    $draftPath   = $targetDir . '/' . getPageFilename($lang, true);

    if (!is_dir($targetDir)) {
        createDirectory($targetDir);
    }

    $hasPublish = file_exists($publishPath);
    $hasDraft   = file_exists($draftPath);

    $publishSaved = true;
    $draftSaved   = true;
    $base         = [];

    // Apply to both files before writing
    if ($hasPublish || !$hasDraft) {
        // Broken file -> throw, otherwise only settings are left
        $base = readJsonFileIfExists($publishPath);
        $base = applyPageSettings($base, $_POST);
    }
    if ($hasDraft) {
        $draftContent = readJsonFileIfExists($draftPath, $base);
        $draftContent = applyPageSettings($draftContent, $_POST);
    }

    if ($hasPublish || !$hasDraft) {
        $publishSaved = writeJsonFile($publishPath, $base);
    }
    if ($hasDraft) {
        $draftSaved = writeJsonFile($draftPath, $draftContent);
    }

    // Changes to page metadata
    // invalidate all structural caches immediately.
    if ($publishSaved && $draftSaved) {
        invalidateTreeCache();
        invalidateSearchIndex();
        rebuildNavLinksCache();
        clearCache();
        $response['success'] = true;
        $response['message'] = 'Page settings saved.';
    } else {
        $response['message'] = 'Failed to write one or more files.';
    }
} else {
    $response['message'] = 'Invalid path.';
}
