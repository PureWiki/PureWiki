<?php
/**
 * PureWiki - Admin Layout Head
 *
 * Reusable HTML <head> for admin pages
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

if (!isset($lang)) {
    $lang = function_exists('getDashboardLanguage') ? getDashboardLanguage() : 'en';
}
if (!isset($theme)) {
    $theme = function_exists('getDashboardTheme') ? getDashboardTheme() : 'dark';
}
$themeAttr = $theme === 'light' ? ' data-theme="light"' : '';

if (!isset($pageTitle)) {
    $pageTitle = 'PureWiki';
}

$dashboardConfig = function_exists('getGlobalConfig') ? getGlobalConfig() : [];
if (!empty($dashboardConfig['wiki_favicon'])) {
    $dashboardFavicon = $dashboardConfig['wiki_favicon'];
    if (str_starts_with($dashboardFavicon, '/')) {
        $dashboardFavicon = BASE_PATH . $dashboardFavicon;
    }
} else {
    $dashboardFavicon = BASE_PATH . '/purewiki/assets/icons/favicon.svg';
}
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($lang); ?>"<?php echo $themeAttr; ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(getCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link rel="icon" href="<?php echo htmlspecialchars($dashboardFavicon); ?>">
    <link rel="stylesheet" href="<?php echo getAssetUrl('/purewiki/assets/css/core.css'); ?>">
<?php
if (!isset($skipNotifyCss) || !$skipNotifyCss) {
    echo '    <link rel="stylesheet" href="' . getAssetUrl('/purewiki/assets/css/notify.css') . '">' . "\n";
}
if (isset($extraCss)) {
    foreach ((array)$extraCss as $cssFile) {
        echo '    <link rel="stylesheet" href="' . htmlspecialchars($cssFile) . '">' . "\n";
    }
}
?>
    <?php
    if (class_exists('AssetManager')) {
        AssetManager::requireIconify();
        if (isset($requireCroppie) && $requireCroppie) {
            AssetManager::requireCroppie();
        }
        echo AssetManager::getStyles();
        echo AssetManager::getScripts('head');
    }
    if (isset($extraHead)) {
        echo $extraHead;
    }
    ?>
    <script>
        window.PW_BASE_PATH = '<?php echo addslashes(BASE_PATH); ?>';
        (function() {
            try {
                var w = localStorage.getItem('pw-sidebar-width');
                if (w && window.innerWidth > 800) {
                    var width = parseInt(w, 10);
                    if (!isNaN(width) && width >= 180 && width <= 700) {
                        document.documentElement.style.setProperty('--pw-sidebar-width', width + 'px');
                    }
                }
            } catch(e) {}
        })();
    </script>
<?php if (class_exists('ExtensionLoader')):
        ExtensionLoader::doAction('admin.head_css');
        ExtensionLoader::doAction('admin.head_js');
    endif; ?>
</head>
