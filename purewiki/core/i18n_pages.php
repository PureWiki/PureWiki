<?php
/**
 * PureWiki - i18n Pages Core Module
 *
 * Helper functions for handling multilingual page content.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/fs.php';

/** Get configured supported languages */
function getSupportedPageLangs(): array {
    $config = getGlobalConfig();
    if (empty($config['i18n_enabled'])) {
        return [];
    }
    return $config['i18n_supported_langs'] ?? [];
}

/** Get configured default language */
function getDefaultPageLang(): string {
    $config = getGlobalConfig();
    return $config['i18n_default_lang'] ?? 'en';
}

/** Detect language prefix from URL path */
function detectLangFromPath(string $path): string {
    $config = getGlobalConfig();
    if (empty($config['i18n_enabled'])) {
        return '';
    }

    $supported = getSupportedPageLangs();
    $defaultLang = getDefaultPageLang();
    $validPrefixes = array_merge([$defaultLang], $supported);
    
    if (empty($validPrefixes)) {
        return '';
    }

    $cleanPath = trim($path, '/');
    if ($cleanPath === '') return '';
    $parts = explode('/', $cleanPath);

    if (in_array($parts[0], $validPrefixes, true)) {
        return $parts[0];
    }

    return '';
}

/** Strip language prefix from URL path */
function stripLangPrefix(string $path, string $lang): string {
    if (empty($lang)) {
        return $path;
    }

    $prefix = '/' . $lang;
    
    if ($path === $prefix) {
        return '/';
    }

    if (str_starts_with($path, $prefix . '/')) {
        return substr($path, strlen($prefix));
    }

    return $path;
}

/** Returns true if value is empty or a language code like "de" or "en-us". */
function isValidPageLang(mixed $lang): bool {
    return $lang === '' || (is_string($lang) && preg_match('/^[a-z]{2}(-[a-z]{2})?$/iD', $lang) === 1);
}

/** Resolve filename for a specific language */
function getPageFilename(string $lang, bool $isDraft = false): string {
    if (empty($lang)) {
        return $isDraft ? 'page.draft.json' : 'page.json';
    }
    return $isDraft ? 'page.draft.' . $lang . '.json' : 'page.' . $lang . '.json';
}

/** Adds the language prefix to an internal URL if page has a published translation */
function localizePageUrl(string $url, string $lang): string {
    if ($lang === '' || str_starts_with($url, '//') || !str_starts_with($url, BASE_PATH . '/')) {
        return $url;
    }

    $target = substr($url, strlen(BASE_PATH));
    $path = rawurldecode(preg_split('/[?#]/', $target)[0]);
    // Keep URLs that already have a language prefix
    if (detectLangFromPath($path) !== '') return $url;

    $pageFile = rtrim(getPageDir(), '/') . rtrim(sanitizePath($path), '/') . '/' . getPageFilename($lang);
    return file_exists($pageFile) ? BASE_PATH . '/' . $lang . $target : $url;
}

/** Check if page translation exists */
function pageTranslationExists(string $pageDir, string $lang): bool {
    $publishedPath = rtrim($pageDir, '/') . '/' . getPageFilename($lang, false);
    $draftPath = rtrim($pageDir, '/') . '/' . getPageFilename($lang, true);
    
    return file_exists($publishedPath) || file_exists($draftPath);
}
