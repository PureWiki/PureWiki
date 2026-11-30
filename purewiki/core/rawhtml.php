<?php
/**
 * PureWiki - Raw HTML Permissions
 *
 * Functions for checking who is allowed to add or change raw HTML blocks.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/json.php';

/** Checks if current user is allowed to add or change raw HTML. */
function canEditRawHtml(): bool {
    if (hasRole('admin')) return true;
    return hasRole('editor') && !empty(getGlobalConfig()['editor_allow_raw_html']);
}

/** Returns the HTML of all raw blocks as array keys. */
function collectRawHtml(mixed $node): array {
    if (!is_array($node)) return [];

    $found = [];
    if (($node['type'] ?? null) === 'raw' && is_string($node['data']['html'] ?? null)) {
        $found[str_replace(["\r\n", "\r"], "\n", $node['data']['html'])] = true;
    }
    foreach ($node as $child) {
        $found += collectRawHtml($child);
    }
    return $found;
}

/**
 * Checks if current user is allowed to save raw HTML in these blocks.
 * Without permission only raw HTML that already exists is allowed.
 *
 * @param array $blocks     Blocks to save
 * @param array $savedFiles Paths to saved versions of page
 */
function canSaveRawHtml(array $blocks, array $savedFiles): bool {
    if (canEditRawHtml()) return true;

    $newHtml = collectRawHtml($blocks);
    foreach ($savedFiles as $file) {
        if (!$newHtml) break;
        $newHtml = array_diff_key($newHtml, collectRawHtml(readJson($file)));
    }
    return !$newHtml;
}