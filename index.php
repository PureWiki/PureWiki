<?php
/**
 * PureWiki - Main Routing
 *
 * Main routing file that handles all requests for the frontend and dashboard.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

// Main entry point guard
define('PUREWIKI', true);

// Basic routing
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$baseDir = dirname($scriptName);


// Clean path relative to installation directory
if ($baseDir === '/' || $baseDir === '\\') {
    $baseDir = '';
}
if ($baseDir !== '' && str_starts_with($requestUri, $baseDir)) {
    $path = substr($requestUri, strlen($baseDir));
} else {
    $path = $requestUri;
}
$path = '/' . ltrim($path, '/');

// Expose base path as a constant so all redirects and asset URLs stay within the installation sub-directory
define('BASE_PATH', $baseDir);

// Strip query parameters
$path = explode('?', $path)[0];

require_once __DIR__ . '/purewiki/core/exception.php';
require_once __DIR__ . '/purewiki/core/auth.php';
require_once __DIR__ . '/purewiki/core/config.php';
require_once __DIR__ . '/purewiki/core/debug.php';
require_once __DIR__ . '/purewiki/core/extension_loader.php';

// Show simple error page for uncaught exceptions
set_exception_handler(function (Throwable $exception) {
    pw_debug('Unhandled exception', [
        'message' => $exception->getMessage(),
        'file'    => $exception->getFile(),
        'line'    => $exception->getLine(),
        'trace'   => $exception->getTraceAsString(),
    ], 'ERROR', 'index');

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }

    $message = $exception instanceof PureWikiException ? $exception->getMessage() : 'An unexpected error occurred.';

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>Error</title><style>'
        . 'body{max-width:36rem;margin:4rem auto;padding:0 1rem;font-family:system-ui,sans-serif;line-height:1.5;color-scheme:light dark}'
        . 'h1{font-size:1.25rem}.pw-error-hint{color:GrayText}'
        . '</style></head><body><h1>Something went wrong</h1>'
        . '<p>' . htmlspecialchars($message) . '</p>'
        . '<p class="pw-error-hint">Please try again later. If the problem persists, contact the administrator of this site.</p>'
        . '</body></html>';
    exit;
});

ExtensionLoader::boot();

// Setup Redirect Logic
$isSetupAction = str_starts_with($path, '/setup') || (str_starts_with($path, '/purewiki/api.php') && ($_REQUEST['action'] ?? '') === 'setup_wiki');
if (!isSetupCompleted() && !$isSetupAction) {
    header('Location: ' . BASE_PATH . '/setup');
    exit;
}

// Block /setup after completion
if (isSetupCompleted() && str_starts_with($path, '/setup')) {
    header('Location: ' . BASE_PATH . '/dashboard');
    exit;
}

// Generate robots.txt, a real robots.txt is served first by the web server
if ($path === '/robots.txt') {
    $config = getGlobalConfig();
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\n";
    if (!empty($config['seo_prevent_indexing'])) {
        echo "Disallow: /\n";
        exit;
    }
    echo 'Disallow: ' . BASE_PATH . "/dashboard\n";
    echo 'Disallow: ' . BASE_PATH . "/purewiki/api.php\n";
    if (!empty($config['seo_enable_sitemap'])) {
        require_once __DIR__ . '/purewiki/core/http.php';
        echo "\nSitemap: " . getSiteOrigin() . BASE_PATH . "/sitemap.xml\n";
    }
    exit;
}

if ($path === '/sitemap.xml') {
    $config = getGlobalConfig();
    if (!empty($config['seo_enable_sitemap'])) {
        include 'purewiki/frontend/sitemap.php';
        exit;
    }
}

if (str_starts_with($path, '/setup')) {
    include 'purewiki/admin/setup.php';
    exit;
}

if (str_starts_with($path, '/dashboard/login')) {
    include 'purewiki/admin/login.php';
} elseif (str_starts_with($path, '/dashboard')) {
    // Guard: all dashboard routes require authentication
    if (!isLoggedIn()) {
        header('Location: ' . BASE_PATH . '/dashboard/login');
        exit;
    }

    if (str_starts_with($path, '/dashboard/media')) {
        if (!hasRole('editor')) { header('Location: ' . BASE_PATH . '/'); exit; }
        include 'purewiki/admin/media.php';
    } elseif (str_starts_with($path, '/dashboard/settings')) {
        if (!hasRole('admin')) { header('Location: ' . BASE_PATH . '/dashboard'); exit; }
        include 'purewiki/admin/settings.php';
    } elseif (str_starts_with($path, '/dashboard/comments')) {
        if (!hasRole('editor')) { header('Location: ' . BASE_PATH . '/'); exit; }
        include 'purewiki/admin/comments.php';
    } elseif (str_starts_with($path, '/dashboard/trash')) {
        if (!hasRole('admin')) { header('Location: ' . BASE_PATH . '/dashboard'); exit; }
        include 'purewiki/admin/trash.php';
    } elseif (str_starts_with($path, '/dashboard/page-settings')) {
        if (!hasRole('editor')) { header('Location: ' . BASE_PATH . '/'); exit; }
        include 'purewiki/admin/pageSettings.php';
    } elseif (str_starts_with($path, '/dashboard/edit')) {
        if (!hasRole('editor')) { header('Location: ' . BASE_PATH . '/'); exit; }
        include 'purewiki/admin/editor.php';
    } else {
        if (!hasRole('editor')) { header('Location: ' . BASE_PATH . '/'); exit; }
        include 'purewiki/admin/dashboard.php';
    }

} else {
    // Frontend Handling
    require_once __DIR__ . '/purewiki/frontend/renderer.php';
    
    require_once __DIR__ . '/purewiki/core/i18n_pages.php';
    $config = getGlobalConfig();
    $i18nEnabled = !empty($config['i18n_enabled']);
    $currentLang = '';

    if ($i18nEnabled) {
        $currentLang = detectLangFromPath($path);
        if ($currentLang !== '') {
            $defaultLang = $config['i18n_default_lang'] ?? 'en';
            if ($currentLang === $defaultLang) {
                // Redirect default language prefix to clean URL and prevent 404 on default language
                $cleanPath = stripLangPrefix($path, $currentLang);
                if ($cleanPath === '') $cleanPath = '/';
                header('Location: ' . BASE_PATH . $cleanPath, true, 301);
                exit;
            }
            $path = stripLangPrefix($path, $currentLang);
            if ($path === '') $path = '/';
        }
    }

    define('CURRENT_LANG', $currentLang);
    $cacheEnabled = !empty($config['enable_cache']);
    $cacheLifetime = (int)($config['cache_lifetime'] ?? 3600);
    $cacheKey = '';

    require_once __DIR__ . '/purewiki/core/cache.php';
    $resultPage = getRequestedResultPage();

    // Block system folders like _trash. Logged in users can only preview snippets and virtual pages
    $systemPath = sanitizePath($path);
    $isSystemPath = (bool) preg_match('#(^|/)_#', $systemPath);
    if ($isSystemPath && preg_match('#^/_(virtual|snippets)/#', $systemPath) && isset($_GET['preview']) && $_GET['preview'] == '1' && isLoggedIn()) {
        $isSystemPath = false;
    }

    if ($cacheEnabled && !$isSystemPath && !isLoggedIn()) {
        $cacheLang = defined('CURRENT_LANG') ? CURRENT_LANG : '';
        $cacheKey  = $cacheLang ? $cacheLang . ':' . $path : $path;
        $cacheFile = getPageCacheFile($cacheKey, $resultPage);
        // Serve from cache if valid
        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheLifetime) {
            pw_debug('Cache hit', ['path' => $path], 'INFO', 'cache');
            readfile($cacheFile);
            exit;
        }
    }

    // Find the correct page.json
    require_once __DIR__ . '/purewiki/core/fs.php';
    $pagesDir = getPageDir();
    $targetPath = $path; // '/' or '/some/page'
    $safePath = sanitizePath($targetPath);
    
    // Check for preview mode
    $isPreview = isset($_GET['preview']) && $_GET['preview'] == '1' && isLoggedIn();
    if ($isPreview) {
        $cacheEnabled = false; // Disable cache for preview
    }

    $lang = defined('CURRENT_LANG') ? CURRENT_LANG : '';
    $filename = getPageFilename($lang, false);

    if ($isPreview) {
        $draftFilename = getPageFilename($lang, true);
        $draftFile = rtrim($pagesDir, '/') . '/' . (empty($safePath) ? '' : ltrim($safePath, '/') . '/') . $draftFilename;
        if (file_exists($draftFile)) {
            $filename = $draftFilename;
        }
    }

    // If $safePath is empty (root), the file is directly under /pages
    if (empty($safePath)) {
        $pageJsonPath = rtrim($pagesDir, '/') . '/' . $filename;
        $fallbackTitle = 'Startseite';
    } else {
        $pageJsonPath = rtrim($pagesDir, '/') . '/' . ltrim($safePath, '/') . '/' . $filename;
        $fallbackTitle = basename($safePath);
    }

    if ($lang !== '' && !file_exists($pageJsonPath)) {
        $filename = 'page.json';
        if ($isPreview) {
            $defaultDraftFile = rtrim($pagesDir, '/') . '/' . (empty($safePath) ? '' : ltrim($safePath, '/') . '/') . 'page.draft.json';
            if (file_exists($defaultDraftFile)) {
                $filename = 'page.draft.json';
            }
        }
        $pageJsonPath = rtrim($pagesDir, '/') . '/' . (empty($safePath) ? '' : ltrim($safePath, '/') . '/') . $filename;
    }

    // System folders show 404 page
    if ($isSystemPath) {
        $pageJsonPath = '';
    }
    
    // Search page. Real page is prioritized.
    $renderOptions = [];
    if (!empty($config['search_page_enabled']) && $safePath === '/search' && !file_exists($pageJsonPath)) {
        require_once __DIR__ . '/purewiki/core/i18n.php';
        $renderOptions = [
            'pageData' => ['pagetitle' => __f('search.title')],
            'template' => 'system/search',
            'macro'    => 'search_page',
            'noindex'  => true,
        ];
    }

    // Check for redirects before rendering (except in preview mode)
    if (!$isPreview && file_exists($pageJsonPath)) {
        $pageData = readJson($pageJsonPath, null);

        // Redirect is only saved in page.json and applies to all languages
        $redirectData = $lang === '' ? $pageData : readJson(dirname($pageJsonPath) . '/page.json', null);
        $redirectUrl = !empty($redirectData['Settings']['enable_redirect']) ? ($redirectData['Settings']['redirect_url'] ?? '') : '';

        if (str_starts_with($redirectUrl, '/') && !str_starts_with($redirectUrl, '//') && !str_starts_with($redirectUrl . '/', BASE_PATH . '/')) {
            $redirectUrl = BASE_PATH . $redirectUrl;
        }
        $redirectUrl = localizePageUrl($redirectUrl, $lang);
        $currentUrl = BASE_PATH . ($lang === '' ? '' : '/' . $lang) . $path;

        if (!empty($pageData['isPrivate']) && !isLoggedIn()) {
            // Private pages render the 404 page if user is not logged in
            $pageJsonPath = '';
        } elseif ($redirectUrl !== '' && rtrim($redirectUrl, '/') !== rtrim($currentUrl, '/')) {
            // Custom redirect. Skipped if it points to current page
            header('Location: ' . $redirectUrl);
            exit;
        }
    }
    $htmlOutput = renderPage($pageJsonPath, $fallbackTitle, $path, $renderOptions);

    // Save to cache if enabled (only for public users)
    // Skip ?page= on pages without paginated page list
    $validResultPage = $resultPage === 1 || pageRenderFlags()['page'] === $resultPage;
    // Error pages like 404 and pages with failed extension hooks are not cached
    if ($cacheEnabled && $cacheKey && !isLoggedIn() && http_response_code() === 200 && $validResultPage && !ExtensionLoader::hasFailedHooks()) {
        file_put_contents(getPageCacheFile($cacheKey, $resultPage), $htmlOutput);
    }
    // Output the page
    echo $htmlOutput;
}
