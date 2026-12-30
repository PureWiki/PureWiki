<?php
/**
 * PureWiki - API Router
 *
 * Backend API router for handling AJAX/Fetch requests from the dashboard.
 * Dispatches requests to specific action files in the api directory.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

define('PUREWIKI', true);

require_once __DIR__ . "/core/exception.php";

header('Content-Type: application/json');

set_exception_handler(function($exception) {
    if (!headers_sent()) {
        header('HTTP/1.1 500 Internal Server Error');
        header('Content-Type: application/json');
    }

    if (function_exists('pw_debug')) {
        pw_debug('Unhandled exception', [
            'message' => $exception->getMessage(),
            'file'    => $exception->getFile(),
            'line'    => $exception->getLine(),
            'trace'   => $exception->getTraceAsString(),
        ], 'ERROR', 'api');
    }

    // Technical errors can contain server paths
    $message = $exception->getMessage();
    if (!$exception instanceof PureWikiException) {
        error_log('PureWiki: API error: ' . $message . ' in ' . $exception->getFile() . ':' . $exception->getLine());
        $message = 'An unexpected error occurred.';
    }

    $response = [
        'success' => false,
        'message' => $message,
    ];

    // Pass exception code if it's a specific API error (usually not 0)
    if ($exception->getCode() !== 0) {
        $response['code'] = $exception->getCode();
    }

    echo json_encode($response);
    exit;
});

set_error_handler(function($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        // This error code is not included in error_reporting
        return;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

require_once __DIR__ . '/version.php';
require_once __DIR__ . '/core/json.php';
require_once __DIR__ . '/core/fs.php';
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/debug.php';
require_once __DIR__ . '/core/cache.php';
require_once __DIR__ . '/core/tree.php';
require_once __DIR__ . '/core/nav.php';
require_once __DIR__ . '/core/search.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/backup.php';
require_once __DIR__ . '/core/media.php';
require_once __DIR__ . '/core/i18n.php';
require_once __DIR__ . '/core/misc.php';
require_once __DIR__ . '/core/mail.php';
require_once __DIR__ . '/core/http.php';
require_once __DIR__ . '/core/activity.php';
require_once __DIR__ . '/core/extension_loader.php';

ExtensionLoader::boot();

resumeAuth();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if (!$action) {
    echo json_encode(['success' => false, 'message' => 'No action specified.']);
    exit;
}

$response = ['success' => false, 'message' => ''];
$pagesDir = getPageDir();
if (!file_exists($pagesDir)) {
    createDirectory($pagesDir);
}

$apiRoutes = [
    'create_page' => 'pages/create.php',
    'duplicate_page' => 'pages/duplicate.php',
    'delete_page' => 'pages/delete.php',
    'move_page' => 'pages/move.php',
    'drag_drop_page' => 'pages/move.php',
    'rename_folder' => 'pages/rename.php',
    'list_pages' => 'pages/list.php',
    'list_recent_pages' => 'pages/recent.php',
    'get_backlinks' => 'pages/backlinks.php',

    'list_snippets' => 'snippets/list.php',
    'create_snippet' => 'snippets/create.php',
    'delete_snippet' => 'snippets/delete.php',

    'get_page' => 'content/read.php',
    'get_page_langs' => 'content/read.php',
    'save_draft' => 'content/draft.php',
    'delete_draft' => 'content/draft.php',
    'publish_page' => 'content/publish.php',
    'get_page_history' => 'content/history.php',
    'restore_page_version' => 'content/history.php',
    'compare_page_version' => 'content/history.php',
    'save_page_settings' => 'content/settings.php',

    'list_media' => 'media/media.php',
    'upload_media' => 'media/media.php',
    'delete_media' => 'media/media.php',
    'rename_media' => 'media/media.php',

    'acquire_lock' => 'locks/locks.php',
    'release_lock' => 'locks/locks.php',
    'refresh_lock' => 'locks/locks.php',

    'get_config' => 'system/config.php',
    'get_editor_config' => 'system/config.php',
    'save_config' => 'system/config.php',
    'clear_cache' => 'system/cache.php',
    'rebuild_backlinks' => 'system/cache.php',
    'list_users' => 'system/users.php',
    'create_user' => 'system/users.php',
    'delete_user' => 'system/users.php',
    'change_password' => 'system/users.php',
    'change_language' => 'system/users.php',
    'change_theme' => 'system/users.php',
    'change_display_name' => 'system/users.php',
    'set_user_display_name' => 'system/users.php',
    'start_2fa_setup' => 'system/twofactor.php',
    'enable_2fa' => 'system/twofactor.php',
    'disable_2fa' => 'system/twofactor.php',
    'reset_user_2fa' => 'system/twofactor.php',
    'search' => 'system/search.php',
    'logout' => 'system/auth.php',
    'get_system_status' => 'system/status.php',
    'start_bulk_webp' => 'media/bulk_convert.php',
    'get_bulk_webp_status' => 'media/bulk_convert.php',

    'backup_image' => 'media/image_edit.php',
    'restore_image' => 'media/image_edit.php',
    'process_image_edit' => 'media/image_edit.php',

    'list_backups' => 'system/backup.php',
    'start_backup' => 'system/backup.php',
    'get_backup_status' => 'system/backup.php',
    'delete_backup' => 'system/backup.php',
    'download_backup' => 'system/backup.php',

    'check_for_updates' => 'system/update.php',
    'get_update_requirements' => 'system/update.php',
    'download_update' => 'system/update.php',
    'start_pre_update_backup' => 'system/update.php',
    'get_update_backup_status' => 'system/update.php',
    'install_update' => 'system/update.php',
    'cleanup_update' => 'system/update.php',

    'setup_wiki' => 'system/setup.php',

    'get_mail_config' => 'system/mail.php',
    'save_mail_config' => 'system/mail.php',
    'disable_mail' => 'system/mail.php',
    'send_test_mail' => 'system/mail.php',

    'list_trash' => 'trash/list.php',
    'restore_trash_item' => 'trash/restore.php',
    'delete_trash_item' => 'trash/delete.php',
    'empty_trash' => 'trash/empty.php',

    'get_debug_log'      => 'system/debug.php',
    'clear_debug_log'    => 'system/debug.php',

    'list_extensions'    => 'extensions/list.php',
    'toggle_extension'   => 'extensions/toggle.php',
    'uninstall_extension'=> 'extensions/uninstall.php',
    'get_extension_info' => 'extensions/info.php',
    'submit_comment'     => 'comments/submit.php',
    'list_comments'      => 'comments/list.php',
    'list_all_comments'  => 'comments/list_all.php',
    'moderate_comment'   => 'comments/moderate.php',

    'get_activity_log'   => 'system/activity.php',
    'clear_activity_log' => 'system/activity.php',
];

$apiRoutes = ExtensionLoader::applyFilter('api.routes', $apiRoutes);

if (!isset($apiRoutes[$action])) {
    echo json_encode(['success' => false, 'message' => 'Invalid action specified.']);
    exit;
}

// Enforce Authentication and Role-Based Access Control
// Editor Actions are all available actions except admin actions
$publicActions = ['search', 'setup_wiki', 'submit_comment'];
$readerActions = ['logout', 'change_password', 'change_language', 'change_theme', 'change_display_name','start_2fa_setup', 'enable_2fa', 'disable_2fa'];
$adminActions  = [
    'get_config', 'save_config', 'clear_cache', 'rebuild_backlinks', 'list_users', 'create_user', 'delete_user', 'reset_user_2fa', 'set_user_display_name',
    'list_backups', 'start_backup', 'get_backup_status', 'delete_backup', 'download_backup',
    'get_system_status', 'start_bulk_webp', 'get_bulk_webp_status', 'backup_image',
    'restore_image', 'process_image_edit', 'check_for_updates', 'get_update_requirements',
    'download_update', 'start_pre_update_backup', 'get_update_backup_status',
    'install_update', 'cleanup_update',
    'get_mail_config', 'save_mail_config', 'disable_mail', 'send_test_mail',
    'list_trash', 'restore_trash_item', 'delete_trash_item', 'empty_trash',
    'list_extensions', 'toggle_extension', 'uninstall_extension', 'get_extension_info',
    'get_debug_log', 'clear_debug_log', 'list_comments', 'list_all_comments', 'moderate_comment',
];

// Extensions can only add new admin actions
$coreAdminActions = $adminActions;
$adminActions = array_merge($coreAdminActions, ExtensionLoader::applyFilter('api.admin_actions', $adminActions));
$publicActions = array_diff(ExtensionLoader::applyFilter('api.public_actions', $publicActions), $coreAdminActions);

// Check if user is allowed to access the action
// NOTE: Admin also have editor rights, editor also have reader rights and so on...

// Check if action is allowed for public users (not logged in)
if (!in_array($action, $publicActions)) {
    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit; // Action requires login -> deny access
    }
    
    // At this point user is logged in, check for CSRF token
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (!validateCsrfToken($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'CSRF Token invalid.']);
        exit; // CSRF token is invalid -> deny access
    }

    // CSRF token is valid, now check if user has the required role for the action
    if (in_array($action, $adminActions) && !hasRole('admin')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Admin role required.']);
        exit; // Admin role for action required, but user has no admin role -> deny access
    }

    // No admin action, so check if it is a reader action or if user has editor role
    if (!in_array($action, $readerActions) && !hasRole('editor')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Editor role required.']);
        exit; // Not a reader action and user is not an editor -> deny access
    }
    // Continue when:
    // - action doesn't require login
    // - user is logged in and it's a reader action
    // - user is logged in, it's not an admin or reader action, but has editor role
    // - user has admin role
}

$routeTarget = $apiRoutes[$action];
$routeFile = __DIR__ . '/api/' . $routeTarget;

// Allow extensions to provide absolute paths
if (!file_exists($routeFile) && file_exists($routeTarget)) {
    $routeFile = $routeTarget;
}

if (file_exists($routeFile)) {
    require_once $routeFile;
} else {
    $response['message'] = 'Action file not found.';
}

if (isDebugMode()) {
    $logLevel = ($response['success'] ?? false) ? 'INFO' : 'ERROR';
    $logCtx   = ['success' => $response['success'] ?? false];
    if (!($response['success'] ?? false) && !empty($response['message'])) {
        $logCtx['message'] = $response['message'];
    }
    pw_debug("Action: {$action}", $logCtx, $logLevel, 'api');
}

echo json_encode($response);
