<?php
/**
 * PureWiki - System Configuration
 *
 * Manages global wiki settings. Handles retrieving and updating the
 * system config file and rebuilding dependent caches.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

if ($action === 'get_config') {
    $response['success'] = true;
    $response['message'] = 'OK';
    $response['data'] = getGlobalConfig();

} else if ($action === 'get_editor_config') {
    require_once __DIR__ . '/../../core/rawhtml.php';

    // Only return Editor settings
    $editorSettings = [];
    foreach (getGlobalConfig() as $key => $value) {
        if (str_starts_with($key, 'editor_')) $editorSettings[$key] = $value;
    }

    $response['success'] = true;
    $response['message'] = 'OK';
    $response['data'] = $editorSettings;
    $response['can_edit_raw_html'] = canEditRawHtml();

} else if ($action === 'save_config') {
    $configDataRaw = $_POST['config'] ?? '{}';
    $configData = json_decode($configDataRaw, true);
    if (is_array($configData)) {
        saveGlobalConfig($configData);
        $response['success'] = true;
        $response['message'] = 'Settings saved successfully.';
        logActivity('settings_update', 'system');
        clearCache();
    } else {
        $response['message'] = 'Invalid config data.';
    }
}
