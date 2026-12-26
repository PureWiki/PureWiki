<?php
/**
 * PureWiki - HTTP Utilities
 *
 * Shared HTTP/cURL helpers: SSL configuration and remote content fetching.
 * Includes SSRF protection for remote Markdown fetching.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

/**
 * Applies SSL certificate options to a cURL handle.
 *
 * Enables SSL verification and reads the CA bundle path from php.ini
 * (curl.cainfo / openssl.cafile). If no valid CA bundle is found, cURL
 * uses the system default bundle which works on properly configured servers.
 *
 * @param \CurlHandle $ch
 * @return void
 */
function applyCurlSslOptions($ch): void {
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    $caFile = ini_get('curl.cainfo') ?: ini_get('openssl.cafile');

    // Apply manual CA bundle if explicitly defined in php.ini.
    // Otherwise fallback to system defaults (common on misconfigured hosting).
    if ($caFile && file_exists($caFile)) {
        curl_setopt($ch, CURLOPT_CAINFO, $caFile);
    }
}

/** Checks if IP is a public IPv4 address. */
function isPublicIpv4(string $ip): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return false;
    }

    // Not covered by PHP filter flags: 100.64.0.0/10 (CGNAT), 192.0.0.0/24, 198.18.0.0/15 and 224.0.0.0/4 (multicast)
    return !preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])|192\.0\.0|198\.1[89]|22[4-9]|23\d)\./', $ip);
}

/** Returns the IPv4 address of a URL host, null if it does not resolve or any of its addresses is not public. */
function resolvePublicIp(string $url): ?string {
    $host = parse_url($url, PHP_URL_HOST);
    $ips = $host ? gethostbynamel($host) : false;
    if (!$ips) return null;

    foreach ($ips as $ip) {
        if (!isPublicIpv4($ip)) return null;
    }

    return $ips[0];
}

/**
 * Fetches content from a given URL with a timeout.
 *
 * Validates scheme, blocks private IPs, connects only
 * to the checked IP and disables redirect following to prevent bypass via Location headers.
 *
 * @param string $url
 * @return string|false The response body, or false on failure.
 */
function fetchMarkdownUrl(string $url) {
    // Content and TOC use same URL, so fetch only once per request
    static $cache = [];
    if (array_key_exists($url, $cache)) return $cache[$url];
    $cache[$url] = false;

    // Validate URL scheme
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
        return false;
    }

    // Prevent fetching local or internal network IPs
    $ip = resolvePublicIp($url);
    if ($ip === null) {
        error_log("PureWiki: Blocked SSRF attempt for URL: $url");
        return false;
    }

    // No fallback without cURL. PHP streams cannot be pinned to checked IP
    if (!function_exists('curl_init')) {
        error_log('PureWiki: PHP cURL extension is required to fetch remote Markdown.');
        return false;
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    // Disable redirects to prevent an attacker returning a public IP on the
    // pre-flight check but redirecting to an internal IP (SSRF bypass).
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);

    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_USERAGENT, 'PureWiki Fetcher/1.0');

    // Force IPv4 resolution. Some SSRF filters strictly check IPv4 blocks.
    // If cURL uses IPv6, it might bypass the local filter_var validation entirely.
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

    // Connect to checked IP
    curl_setopt($ch, CURLOPT_CONNECT_TO, ["::$ip:"]);

    applyCurlSslOptions($ch);

    $content = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($content === false) {
        error_log("PureWiki cURL Error ($url): " . curl_error($ch));
    }

    if ($httpCode >= 200 && $httpCode < 300 && $content !== false) {
        $cache[$url] = $content;
    }

    return $cache[$url];
}

/** Returns scheme and host of current request, like https://domain.de. */
function getSiteOrigin(): string {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
    return $protocol . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}
