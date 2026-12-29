<?php
/**
 * PureWiki - Block Parser
 *
 * Converts page content to HTML. Handles the conversion of Editor.js blocks
 * 
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

defined('PUREWIKI') || die('Direct access denied.');

require_once realpath(__DIR__ . '/../extern/parsedown/Parsedown.php');
require_once realpath(__DIR__ . '/../extern/parsedownExtra/ParsedownExtra.php');
require_once realpath(__DIR__ . '/../core/fs.php');
require_once realpath(__DIR__ . '/../core/config.php');
require_once realpath(__DIR__ . '/../core/misc.php');

function renderMarkdown(string $text): string {
    static $pd = null;
    if ($pd === null) {
        $pd = new ParsedownExtra();
        $pd->setSafeMode(true);
    }
    return $pd->text($text);
}

/** Adds BASE_PATH and CURRENT_LANG to internal href elements */
function prefixInternalLinks(string $html): string {
    $currentLang = (defined('CURRENT_LANG') && CURRENT_LANG !== '') ? CURRENT_LANG : '';
    $langPrefix  = $currentLang !== '' ? '/' . $currentLang : '';
    $prefix      = BASE_PATH . $langPrefix;

    if ($prefix === '') {
        return $html;
    }
    return preg_replace_callback(
        '/\bhref=(["\'])(\/)(?!\/)([^"\']*)\1/i',
        function ($m) use ($prefix, $currentLang) {
            $path = $m[3];

            // Avoid duplicate language prefixes
            $alreadyHasLang = ($currentLang !== '' && ($path === $currentLang || str_starts_with($path, $currentLang . '/')));
            if (!$alreadyHasLang && function_exists('detectLangFromPath')) {
                $alreadyHasLang = detectLangFromPath('/' . $path) !== '';
            }

            if ($alreadyHasLang) {
                return 'href=' . $m[1] . BASE_PATH . '/' . $path . $m[1];
            }

            return 'href=' . $m[1] . $prefix . '/' . $path . $m[1];
        },
        $html
    );
}

/** Processes external links if open_external_links_new_tab is enabled */
function processExternalLinks(string $html): string {
    $config = getGlobalConfig();
    if (empty($config['open_external_links_new_tab'])) {
        return $html;
    }

    $currentHost = $_SERVER['HTTP_HOST'] ?? '';
    $currentHostName = $currentHost !== '' ? strtolower(parse_url('http://' . $currentHost, PHP_URL_HOST) ?? '') : '';

    return preg_replace_callback(
        '/<a\b([^>]*?)href=(["\'])(.*?)\2([^>]*?)>/i',
        function ($match) use ($currentHostName) {
            $beforeHref = $match[1];
            $quote      = $match[2];
            $href       = $match[3];
            $afterHref  = $match[4];

            $decodedHref = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $scheme = parse_url($decodedHref, PHP_URL_SCHEME);
            $host   = parse_url($decodedHref, PHP_URL_HOST);

            if (!$host && str_starts_with($decodedHref, '//')) {
                $host = parse_url('http:' . $decodedHref, PHP_URL_HOST);
            }

            // Ignore internal links, mailto, tel and same-host URLs
            $isExternal = false;
            if ($host) {
                $host = strtolower($host);
                if ($currentHostName === '' || $host !== $currentHostName) {
                    if (!$scheme || in_array(strtolower($scheme), ['http', 'https'], true)) {
                        $isExternal = true;
                    }
                }
            }
            if (!$isExternal) {
                return $match[0];
            }

            // Strip existing target and rel to avoid duplicates
            $otherAttrs = trim(preg_replace('/\s+/', ' ', preg_replace('/\b(target|rel)=(["\']).*?\2/i', '', $beforeHref . ' ' . $afterHref)));
            $attrs = $otherAttrs !== '' ? ' ' . $otherAttrs : '';
            return '<a href=' . $quote . $href . $quote . $attrs . ' target="_blank" rel="noopener noreferrer">';
        },
        $html
    );
}

function generateAnchor(string $text): string {
    $clean = replaceSpecialChars(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5));
    return strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $clean), '-'));
}

/** Adds IDs to header tags without existing id */
function addHeaderAnchor(string $renderedHtml): string {
    if ($renderedHtml === '') return '';

    // Matches h1 to h6 tags without existing id
    $pattern = '/<(h[1-6])(?![^>]*\bid=)[^>]*>(.*?)<\/\1>/si';

    return preg_replace_callback($pattern, function ($match) {
        $tag     = $match[1]; // h1 ... h6
        $content = $match[2]; // inner HTML
        $id      = generateAnchor(strip_tags($content));
        return str_replace("<{$tag}", "<{$tag} id=\"" . htmlspecialchars($id, ENT_QUOTES) . "\"", $match[0]);
    }, $renderedHtml);
}

require_once __DIR__ . '/../core/http.php';
require_once __DIR__ . '/../core/asset_manager.php';
require_once __DIR__ . '/../core/json.php';
require_once __DIR__ . '/../core/tree.php';
require_once __DIR__ . '/../core/media.php';
require_once __DIR__ . '/../core/i18n.php';

/** Checks if a link URL is relative or uses http, https, mailto or tel. */
function isSafeLinkUrl(string $url): bool {
    $url = preg_replace('/[\s\x00-\x1f\x7f]+/', '', $url);

    if (!preg_match('~^([^/?#:]*):~', $url, $match)) return true;
    return in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel'], true);
}

/** Returns provider, id and hash of YouTube, Vimeo or local video url, null if unsupported. */
function parseVideoUrl(string $url): ?array {
    $url = trim($url);

    // Local file, path is used as id
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
        if (!preg_match('#^/[^\x00-\x1f"\'<>\\\\?\#]+\.(mp4|webm|mov|ogv)$#i', $url) || str_contains($url, '..')) return null;
        return ['provider' => 'file', 'id' => $url, 'hash' => ''];
    }

    $parts = parse_url($url);
    if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) return null;

    $host = preg_replace('/^(www|m)\./', '', strtolower($parts['host'] ?? ''));
    $path = $parts['path'] ?? '';
    parse_str($parts['query'] ?? '', $query);

    if ($host === 'youtu.be' || $host === 'youtube.com' || $host === 'youtube-nocookie.com') {
        if ($host === 'youtu.be') {
            $id = explode('/', ltrim($path, '/'))[0];
        } elseif (preg_match('#^/(?:shorts|embed|live)/([^/]+)#', $path, $m)) {
            $id = $m[1];
        } else {
            $id = is_string($query['v'] ?? null) ? $query['v'] : '';
        }
        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? ['provider' => 'youtube', 'id' => $id, 'hash' => ''] : null;
    }

    // Vimeo videos need hash in path or as h parameter
    if ($host === 'vimeo.com' && preg_match('#^/(\d+)(?:/([A-Za-z0-9]+))?/?$#', $path, $m)) {
        return ['provider' => 'vimeo', 'id' => $m[1], 'hash' => $m[2] ?? ''];
    }
    if ($host === 'player.vimeo.com' && preg_match('#^/video/(\d+)/?$#', $path, $m)) {
        $hash = is_string($query['h'] ?? null) && preg_match('/^[A-Za-z0-9]+$/', $query['h']) ? $query['h'] : '';
        return ['provider' => 'vimeo', 'id' => $m[1], 'hash' => $hash];
    }

    return null;
}

/** Returns icon name if valid, otherwise empty string */
function sanitizeIconName(string $icon): string {
    $icon = trim($icon);
    return preg_match('/^[a-zA-Z0-9_\-:]+$/D', $icon) ? $icon : '';
}

/** Returns CSS value like color or size if valid, otherwise empty string */
function sanitizeCssValue(string $value): string {
    // Prevent other css rules with : and ;
    $value = trim($value);
    return preg_match('~^[a-zA-Z0-9#(),.%/+_\s-]+$~D', $value) ? $value : '';
}

/**
 * Sanitizes inline HTML from Editor.js block text.
 * Decodes all HTML entities, escapes everything, then restores only the known Editor.js tags.
 */
function sanitizeInlineHtml(string $text): string {
    $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $html    = htmlspecialchars($decoded, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    // NOTE: Also add new tags in editor-sanitize.js
    // Restore all static, attribute-free tokens in one pass
    $search  = [];
    $replace = [];

    foreach (['b', 'strong', 'i', 'em', 'u', 's', 'del', 'sub', 'sup'] as $tag) {
        $search[]  = '&lt;' . $tag . '&gt;';
        $replace[] = '<' . $tag . '>';
        $search[]  = '&lt;/' . $tag . '&gt;';
        $replace[] = '</' . $tag . '>';
    }

    // <br> variants
    $search[]  = '&lt;br&gt;';   $replace[] = '<br>';
    $search[]  = '&lt;br/&gt;';  $replace[] = '<br>';
    $search[]  = '&lt;br /&gt;'; $replace[] = '<br>';

    // Closing and opening tags for attribute-capable elements
    foreach (['code', 'mark', 'span', 'a'] as $tag) {
        $search[]  = '&lt;/' . $tag . '&gt;';
        $replace[] = '</' . $tag . '>';
        $search[]  = '&lt;' . $tag . '&gt;';
        $replace[] = '<' . $tag . '>';
    }

    $html = str_replace($search, $replace, $html);

    // Restore tags that carry a class attribute
    // Class values are already safe because whitelist enforces [a-zA-Z0-9_\- ]
    foreach (['code', 'mark', 'span'] as $tag) {
        $html = preg_replace(
            '/&lt;' . $tag . '\s+class=&quot;([a-zA-Z0-9_\-\s]*)&quot;&gt;/i',
            '<' . $tag . ' class="$1">',
            $html
        );
    }

    // Restore <a href="..."> with URL validation. Unsafe URLs lose href but keep link text
    $html = preg_replace_callback(
        '/&lt;a\s+href=&quot;((?:[^&"]|&amp;)*)&quot;(?:[^&]|&amp;|&quot;)*?&gt;/i',
        static function (array $m): string {
            $href = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            if (!isSafeLinkUrl($href)) return '<a>';
            return '<a href="' . htmlspecialchars($href, ENT_QUOTES) . '">';
        },
        $html
    );

    // Restore </iconify-icon>
    $html = str_replace('&lt;/iconify-icon&gt;', '</iconify-icon>', $html);

    // Restore <iconify-icon ...> with all attributes
    $html = preg_replace_callback(
        '/&lt;iconify-icon\s+([^>]*?)&gt;/i',
        static function (array $m): string {
            $attrStr = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $allowed = [];

            if (preg_match('/icon="([a-zA-Z0-9_\-:]+)"/i', $attrStr, $iconMatch)) {
                $allowed[] = 'icon="' . htmlspecialchars($iconMatch[1], ENT_QUOTES) . '"';
            }

            if (preg_match('/class="([a-zA-Z0-9_\-\s]+)"/i', $attrStr, $classMatch)) {
                $allowed[] = 'class="' . htmlspecialchars($classMatch[1], ENT_QUOTES) . '"';
            }

            if (preg_match('/style="([^"]+)"/i', $attrStr, $styleMatch)) {
                $safeRules = [];
                $declarations = explode(';', $styleMatch[1]);
                foreach ($declarations as $decl) {
                    $parts = explode(':', $decl, 2);
                    if (count($parts) === 2) {
                        $prop = strtolower(trim($parts[0]));
                        $val  = trim($parts[1]);
                        if (in_array($prop, ['font-size', 'color', 'padding', 'margin', 'vertical-align', 'display'], true)) {
                            if (!preg_match('/[<>()\'"\\\\]|url|expression/i', $val)) {
                                $safeRules[] = $prop . ': ' . $val;
                            }
                        }
                    }
                }
                if (!empty($safeRules)) {
                    $allowed[] = 'style="' . htmlspecialchars(implode('; ', $safeRules), ENT_QUOTES) . '"';
                }
            }

            if (empty($allowed)) {
                return '';
            }

            return '<iconify-icon ' . implode(' ', $allowed) . '>';
        },
        $html
    );

    return $html;
}

function parseBlocksToHtml(array $blocks, string $contextPath = '/', ?array $mainBlocks = null): string {
    $parts = [];

    foreach ($blocks as $block) {
        // Only extensions may set this
        if (is_array($block)) unset($block['_rendered']);

        if (class_exists('ExtensionLoader')) {
            $block = ExtensionLoader::applyFilter('parser.block', $block, ['contextPath' => $contextPath]);
        }

        $type = isset($block['_rendered']) ? '_rendered' : ($block['type'] ?? '');
        $data = $block['data'] ?? [];
        $cssClass  = trim($block['tunes']['cssClassTune']['cssClass'] ?? '');
        $alignment = trim($block['tunes']['textAlignTune']['alignment'] ?? '');
        $allowedAlignments = ['left', 'center', 'right', 'justify'];
        if (!in_array($alignment, $allowedAlignments, true)) {
            $alignment = '';
        }

        // Skip hidden blocks during rendering
        if (!empty($block['tunes']['hiddenBlockTune']['hidden'])) {
            continue;
        }

        $partsBefore = count($parts);

        switch ($type) {
            // HTML from extension
            case '_rendered':
                $parts[] = $block['_rendered'] ?? '';
                break;

            case 'paragraph':
                $text = prefixInternalLinks(sanitizeInlineHtml($data['text'] ?? ''));
                $parts[] = '<p>' . $text . '</p>';
                break;

            case 'header':
                $level = isset($data['level']) ? (int)$data['level'] : 2;
                if ($level < 1 || $level > 6) $level = 2;
                $text = prefixInternalLinks(sanitizeInlineHtml($data['text'] ?? ''));
                $anchor = generateAnchor($text);
                $parts[] = '<h' . $level . ' id="' . $anchor . '">' . $text . '</h' . $level . '>';
                break;

            case 'toc':
                $start = $data['startLevel'] ?? 1;
                $end = $data['endLevel'] ?? 6;
                $tocTitle = trim($data['title'] ?? '') ?: 'Table of Contents';
                $tocLines = [];

                $sourceBlocks = ($mainBlocks !== null) ? $mainBlocks : $blocks;

                foreach ($sourceBlocks as $b) {
                    $bType = $b['type'] ?? '';

                    if ($bType === 'header') {
                        $hData  = $b['data'] ?? [];
                        $hLevel = (int)($hData['level'] ?? 2);
                        if ($hLevel >= $start && $hLevel <= $end) {
                            $hText  = sanitizeInlineHtml($hData['text'] ?? '');
                            $anchor = generateAnchor($hText);
                            // Plain text only, links in the heading would end up nested in the TOC link
                            $tocLines[] = '    <li class="pw-toc-level-' . $hLevel . '"><a href="#' . $anchor . '">' . strip_tags($hText) . '</a></li>';
                        }

                    } elseif ($bType === 'markdown') {
                        $mdRaw = $b['data']['markdown'] ?? '';
                        if ($mdRaw === '') continue;
                        preg_match_all('/^(#{1,6})\s+(.+)$/m', $mdRaw, $mdMatches, PREG_SET_ORDER);
                        foreach ($mdMatches as $m) {
                            $hLevel = strlen($m[1]);
                            if ($hLevel >= $start && $hLevel <= $end) {
                                $hText  = trim(strip_tags($m[2]));
                                $anchor = generateAnchor($hText);
                                $tocLines[] = '    <li class="pw-toc-level-' . $hLevel . '"><a href="#' . $anchor . '">' . htmlspecialchars($hText, ENT_QUOTES) . '</a></li>';
                            }
                        }

                    } elseif ($bType === 'liveMarkdown') {
                        $lmUrl = $b['data']['url'] ?? '';
                        if ($lmUrl === '') continue;
                        $lmRaw = fetchMarkdownUrl($lmUrl) ?: '';
                        if ($lmRaw === '') continue;
                        preg_match_all('/^(#{1,6})\s+(.+)$/m', $lmRaw, $lmMatches, PREG_SET_ORDER);
                        foreach ($lmMatches as $m) {
                            $hLevel = strlen($m[1]);
                            if ($hLevel >= $start && $hLevel <= $end) {
                                $hText  = trim(strip_tags($m[2]));
                                $anchor = generateAnchor($hText);
                                $tocLines[] = '    <li class="pw-toc-level-' . $hLevel . '"><a href="#' . $anchor . '">' . htmlspecialchars($hText, ENT_QUOTES) . '</a></li>';
                            }
                        }
                    }
                }

                if (!empty($tocLines)) {
                    $parts[] = '<div class="pw-toc-container">' . PHP_EOL
                        . '  <div class="pw-toc-title">' . htmlspecialchars($tocTitle, ENT_QUOTES) . '</div>' . PHP_EOL
                        . '  <ul>' . PHP_EOL
                        . implode(PHP_EOL, $tocLines) . PHP_EOL
                        . '  </ul>' . PHP_EOL
                        . '</div>';
                }
                break;

            case 'list':
                $items = $data['items'] ?? [];
                $style = $data['style'] ?? 'unordered';
                $isChecklist = ($style === 'checklist');
                $tag = ($style === 'ordered') ? 'ol' : 'ul';

                $renderListItems = function ($items, $tag) use (&$renderListItems, $isChecklist) {
                    $html = '<' . $tag . '>';
                    foreach ($items as $item) {
                        $itemText = is_array($item)
                            ? prefixInternalLinks(sanitizeInlineHtml($item['content'] ?? ''))
                            : prefixInternalLinks(sanitizeInlineHtml($item ?? ''));

                        if ($isChecklist && is_array($item)) {
                            $checked = !empty($item['meta']['checked']) ? ' checked disabled' : ' disabled';
                            $itemText = '<input type="checkbox"' . $checked . '> ' . $itemText;
                        }

                        $children = (is_array($item) && !empty($item['items'])) ? $item['items'] : [];
                        $html .= '<li>' . $itemText;
                        if (!empty($children)) {
                            $html .= $renderListItems($children, $tag);
                        }
                        $html .= '</li>';
                    }
                    $html .= '</' . $tag . '>';
                    return $html;
                };

                $parts[] = $renderListItems($items, $tag);
                break;

            case 'delimiter':
                $parts[] = '<hr>';
                break;

            case 'raw':
                $parts[] = $data['html'] ?? '';
                break;

            case 'code':
                AssetManager::requirePrism();
                AssetManager::requireIconify();
                $code = htmlspecialchars($data['code'] ?? '', ENT_QUOTES);
                $lang = htmlspecialchars($data['language'] ?? 'none', ENT_QUOTES);
                $class = ($lang !== 'none') ? ' class="language-' . $lang . '"' : '';
                $parts[] = '<div class="pw-code-wrapper">' . PHP_EOL
                    . '  <button class="pw-code-copy" title="Copy to clipboard" aria-label="Copy to clipboard"><iconify-icon icon="mdi:content-copy"></iconify-icon></button>' . PHP_EOL
                    . '  <pre' . $class . '><code' . $class . '>' . $code . '</code></pre>' . PHP_EOL
                    . '</div>';
                break;

            case 'table':
                $rows = $data['content'] ?? [];
                $withHeadings = $data['withHeadings'] ?? false;
                $tableParts = ['<table>'];
                foreach ($rows as $i => $row) {
                    $tag = ($withHeadings && $i === 0) ? 'th' : 'td';
                    $cells = [];
                    foreach ($row as $cell) {
                        $cellText = sanitizeInlineHtml($cell ?? '');
                        $cells[] = '    <' . $tag . '>' . $cellText . '</' . $tag . '>';
                    }
                    $tableParts[] = '  <tr>' . PHP_EOL . implode(PHP_EOL, $cells) . PHP_EOL . '  </tr>';
                }
                $tableParts[] = '</table>';
                $parts[] = implode(PHP_EOL, $tableParts);
                break;

            case 'image':
                $url = $data['url'] ?? '';
                $caption = htmlspecialchars(html_entity_decode($data['caption'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES);
                $showCaption = isset($data['showCaption']) ? (bool)$data['showCaption'] : true;

                if ($url) {
                    $webpUrl = getWebpUrl($url);
                    // prevent layout shifts by adding width and height
                    $size = getLocalImageSize($webpUrl);
                    $sizeAttrs = $size ? ' width="' . $size[0] . '" height="' . $size[1] . '"' : '';
                    if (str_starts_with($webpUrl, '/') && !str_starts_with($webpUrl, '//')) {
                        $webpUrl = BASE_PATH . $webpUrl;
                    }
                    $figParts = ['<figure>', '  <img src="' . htmlspecialchars($webpUrl, ENT_QUOTES) . '" alt="' . $caption . '"' . $sizeAttrs . ' loading="lazy" decoding="async">'];
                    if ($caption && $showCaption) {
                        $figParts[] = '  <figcaption>' . $caption . '</figcaption>';
                    }
                    $figParts[] = '</figure>';
                    $parts[] = implode(PHP_EOL, $figParts);
                }
                break;

            case 'video':
                $video = parseVideoUrl($data['url'] ?? '');
                if (!$video) break;

                $aspects = ['16:9' => '16/9', '4:3' => '4/3', '1:1' => '1/1', '9:16' => '9/16'];
                $aspectKey = isset($aspects[$data['aspect'] ?? '']) ? $data['aspect'] : '16:9';
                $start = max(0, intval($data['start'] ?? 0));
                $frameStyle = ' style="aspect-ratio: ' . $aspects[$aspectKey] . '"';

                if ($video['provider'] === 'file') {
                    $src = BASE_PATH . $video['id'] . ($start > 0 ? '#t=' . $start : '');
                    $loop = !empty($data['loop']);
                    $hideControls = $loop && !empty($data['hideControls']);
                    $attrs = ($hideControls ? '' : ' controls') . ' preload="metadata" playsinline';
                    // Browsers only autoplay muted videos
                    if (!empty($data['autoplay']) || $hideControls) {
                        $attrs .= ' autoplay muted';
                    } elseif (!empty($data['muted'])) {
                        $attrs .= ' muted';
                    }
                    if ($loop) $attrs .= ' loop';
                    $media = '  <video class="pw-video-frame" src="' . htmlspecialchars($src, ENT_QUOTES) . '"' . $attrs . $frameStyle . '></video>';
                } else {
                    AssetManager::requireVideoConsent();
                    if ($video['provider'] === 'youtube') {
                        $providerName = 'YouTube';
                        $privacyUrl = 'https://policies.google.com/privacy';
                        $embedUrl = 'https://www.youtube-nocookie.com/embed/' . $video['id'] . '?autoplay=1' . ($start > 0 ? '&start=' . $start : '');
                    } else {
                        $providerName = 'Vimeo';
                        $privacyUrl = 'https://vimeo.com/privacy';
                        // Vimeo expects privacy hash
                        $embedUrl = 'https://player.vimeo.com/video/' . $video['id'] . '?'
                            . ($video['hash'] !== '' ? 'h=' . $video['hash'] . '&' : '') . 'dnt=1&autoplay=1' . ($start > 0 ? '#t=' . $start . 's' : '');
                    }
                    // The iframe is only created after a click, nothing loads before that for privacy reasons
                    $media = '  <div class="pw-video-frame pw-video-consent" data-src="' . htmlspecialchars($embedUrl, ENT_QUOTES) . '" data-title="' . $providerName . ' video"' . $frameStyle . '>' . PHP_EOL
                        . '    <button type="button" class="pw-video-play" aria-label="Play video from ' . $providerName . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></button>' . PHP_EOL
                        . '    <p class="pw-video-notice">Playing this video loads content from ' . $providerName . ' and sends data to them.<br><a href="' . $privacyUrl . '" target="_blank" rel="noopener noreferrer">Privacy policy</a></p>' . PHP_EOL
                        . '  </div>';
                }

                $parts[] = '<figure class="pw-video pw-video--' . str_replace(':', '-', $aspectKey) . '">' . PHP_EOL . $media . PHP_EOL . '</figure>';
                break;

            case 'callout':
                $style    = htmlspecialchars($data['style'] ?? $data['type'] ?? 'info', ENT_QUOTES);
                $header   = sanitizeInlineHtml($data['header'] ?? '');
                $text     = prefixInternalLinks(sanitizeInlineHtml($data['text'] ?? $data['message'] ?? ''));
                $showIcon = $data['showIcon'] ?? true;
                $iconName = sanitizeIconName($data['icon'] ?? '');

                $defaultIcons = ['info' => 'mdi:information-outline', 'warning' => 'mdi:alert-outline', 'important' => 'mdi:alert-circle-outline'];
                $resolvedIcon = $iconName ?: ($defaultIcons[$style] ?? 'mdi:information-outline');

                $calloutParts = ['<div class="pw-callout pw-callout-' . $style . '">'];
                if ($showIcon) {
                    AssetManager::requireIconify();
                    $calloutParts[] = '  <iconify-icon icon="' . $resolvedIcon . '" class="pw-callout-icon"></iconify-icon>';
                }
                $calloutParts[] = '  <div class="pw-callout-content">';
                if ($header) {
                    $calloutParts[] = '    <strong class="pw-callout-header">' . $header . '</strong>';
                }
                $calloutParts[] = '    <div>' . $text . '</div>';
                $calloutParts[] = '  </div>';
                $calloutParts[] = '</div>';
                $parts[] = implode(PHP_EOL, $calloutParts);
                break;

            case 'markdown':
                $mdText = $data['markdown'] ?? '';
                // Use addHeaderAnchor function as ids are not added to headers by parsedown as for version 1.8.0
                // TODO: Remove this function when parsedown supports adding ids to headers
                $parts[] = addHeaderAnchor(prefixInternalLinks(renderMarkdown($mdText)));
                break;

            case 'liveMarkdown':
                $url = $data['url'] ?? '';
                $headerFilter = trim($data['header'] ?? '');
                if ($url) {
                    $fetchedContent = fetchMarkdownUrl($url);
                    if ($fetchedContent !== false) {
                        if ($headerFilter !== '' && preg_match('/^(#{1,6})\s+(.+)$/', $headerFilter, $hMatch)) {
                            $filterLevel = strlen($hMatch[1]);
                            $filterText  = trim($hMatch[2]);
                            $lines       = explode("\n", $fetchedContent);
                            $capture     = false;
                            $section     = [];

                            foreach ($lines as $line) {
                                if (preg_match('/^(#{1,6})\s+(.+)$/', $line, $lm)) {
                                    $lineLevel = strlen($lm[1]);
                                    $lineText  = trim($lm[2]);
                                    if ($capture) {
                                        if ($lineLevel <= $filterLevel) {
                                            break;
                                        }
                                    } elseif ($lineLevel === $filterLevel && strcasecmp($lineText, $filterText) === 0) {
                                        $capture = true;
                                        $section[] = $line;
                                        continue;
                                    }
                                }
                                if ($capture) {
                                    $section[] = $line;
                                }
                            }

                            if (!empty($section)) {
                                $fetchedContent = implode("\n", $section);
                            }
                        }
                        // Use addHeaderAnchor function as ids are not added to headers by parsedown as for version 1.8.0
                        // TODO: Remove this function when parsedown supports adding ids to headers
                        $parts[] = addHeaderAnchor(renderMarkdown($fetchedContent));
                    } else {
                        $parts[] = '<div class="pw-livemd-error-msg" style="color: var(--pw-text-muted); font-style: italic; padding: 10px; border: 1px dashed var(--pw-border); border-radius: 4px;">Content not available at the moment</div>';
                    }
                }
                break;

            case 'pagelist':
                if (($data['style'] ?? 'list') === 'cards') {
                    $parts[] = renderPageCards($data, $contextPath);
                    break;
                }

                $startPath = sanitizeRelativePath($data['startPath'] ?? '');
                $boldHeadings = isset($data['boldHeader']) ? (bool)$data['boldHeader'] : false;

                $pagesDir = getPageDir();
                $targetDir = $pagesDir . DIRECTORY_SEPARATOR . $startPath;

                if (is_dir($targetDir)) {
                    if (function_exists('getCachedPagesTree')) {
                        $pageLang = defined('CURRENT_LANG') ? CURRENT_LANG : '';
                        $tree = getCachedPagesTree($targetDir, $startPath, $pageLang);
                        if (function_exists('buildNavTree')) {
                            $parts[] = buildNavTree($tree, $contextPath, $boldHeadings);
                        }
                    }
                }
                break;

            case 'block':
                $bgColor = sanitizeCssValue($data['bgColor'] ?? '');
                $textColor = sanitizeCssValue($data['textColor'] ?? '');
                $padding = $data['padding'] ?? '0';
                $margin = $data['margin'] ?? '0';
                $fullsize = !empty($data['fullsize']);
                $link = trim($data['link'] ?? '');
                if (!isSafeLinkUrl($link)) $link = '';
                $alignH = $data['alignH'] ?? 'left';
                $alignV = $data['alignV'] ?? 'top';
                $minHeight = intval($data['minHeight'] ?? 0);
                $innerBlocks = $data['blocks'] ?? [];
                $innerHtml = parseBlocksToHtml($innerBlocks, $contextPath);

                $spacingToCss = function ($val) {
                    if (!$val || $val === '0') return '';
                    $parts = preg_split('/\s+/', trim($val));
                    $px = [];
                    foreach ($parts as &$v) {
                        $px[] = intval($v) . 'px';
                    }
                    unset($v);
                    return implode(' ', $px);
                };

                $styles = ['display:flex', 'flex-direction:column'];
                if ($bgColor) $styles[] = 'background-color:' . htmlspecialchars($bgColor, ENT_QUOTES);
                if ($textColor) $styles[] = 'color:' . htmlspecialchars($textColor, ENT_QUOTES);
                $padCss = $spacingToCss($padding);
                if ($padCss) $styles[] = 'padding:' . $padCss;
                $marCss = $spacingToCss($margin);
                if ($marCss) $styles[] = 'margin:' . $marCss;
                if ($minHeight > 0) $styles[] = 'min-height:' . $minHeight . 'px';
                if ($fullsize) { $styles[] = 'width:100%'; $styles[] = 'height:100%'; }

                $hMap = ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'];
                $vMap = ['top' => 'flex-start', 'center' => 'center', 'bottom' => 'flex-end'];
                $styles[] = 'align-items:' . ($hMap[$alignH] ?? 'flex-start');
                $styles[] = 'justify-content:' . ($vMap[$alignV] ?? 'flex-start');

                $styleAttr = ' style="' . htmlspecialchars(implode(';', $styles), ENT_QUOTES) . '"';

                if ($link) {
                    $safeLink = htmlspecialchars($link, ENT_QUOTES);
                    $parts[] = '<a href="' . $safeLink . '" class="pw-block-link"><div class="pw-block"' . $styleAttr . '>' . $innerHtml . '</div></a>';
                } else {
                    $parts[] = '<div class="pw-block"' . $styleAttr . '>' . $innerHtml . '</div>';
                }
                break;

            case 'grid':
                $columns = max(2, min(6, intval($data['columns'] ?? 2)));
                $minWidth = max(1, intval($data['minWidth'] ?? 200));
                $cells = $data['cells'] ?? [];
                $gaps = $columns - 1;
                $gridStyle = "grid-template-columns: repeat(auto-fill, minmax(min(100%, max({$minWidth}px, (100% - {$gaps} * 1rem) / {$columns})), 1fr))";
                $gridParts = ['<div class="pw-grid" style="' . htmlspecialchars($gridStyle, ENT_QUOTES) . '">'];
                foreach ($cells as $gridCell) {
                    $cellBlocks = $gridCell['blocks'] ?? [];
                    $cellHtml = parseBlocksToHtml($cellBlocks, $contextPath);
                    $gridParts[] = '<div class="pw-grid-cell">' . $cellHtml . '</div>';
                }
                $gridParts[] = '</div>';
                $parts[] = implode(PHP_EOL, $gridParts);
                break;

            case 'accordion':
                $items = $data['items'] ?? [];
                $accParts = ['<div class="pw-accordion">'];
                foreach ($items as $accItem) {
                    $title = htmlspecialchars($accItem['title'] ?? '', ENT_QUOTES);
                    $open = !empty($accItem['defaultOpen']) ? ' open' : '';
                    $innerBlocks = $accItem['blocks'] ?? [];
                    $innerHtml = parseBlocksToHtml($innerBlocks, $contextPath);

                    $accParts[] = '<details class="pw-accordion-item"' . $open . '>';
                    $accParts[] = '  <summary class="pw-accordion-header">' . $title . '</summary>';
                    $accParts[] = '  <div class="pw-accordion-body">' . $innerHtml . '</div>';
                    $accParts[] = '</details>';
                }
                $accParts[] = '</div>';
                $parts[] = implode(PHP_EOL, $accParts);
                break;

            case 'pageinclude':
                $pagePath = $data['pagePath'] ?? '';
                if ($pagePath) {
                    $parts[] = renderPageInclude($pagePath, $contextPath);
                }
                break;

            case 'snippet':
                $snippetName = $data['snippetName'] ?? '';
                if ($snippetName) {
                    $parts[] = renderSnippet($snippetName, $contextPath);
                }
                break;

            case 'math':
                AssetManager::requireKaTeX();
                $mathCode = htmlspecialchars($data['math'] ?? '', ENT_QUOTES);
                // KaTeX replaces the raw formula, so it only shows without JavaScript
                $parts[] = '<div class="pw-math-block" data-math="' . $mathCode . '">' . $mathCode . '</div>';
                break;

            case 'icon':
                AssetManager::requireIconify();
                $iconName = sanitizeIconName($data['icon'] ?? '');
                if ($iconName !== '') {
                    $size    = sanitizeCssValue($data['size'] ?? '');
                    $color   = sanitizeCssValue($data['color'] ?? '');
                    $padding = sanitizeCssValue($data['padding'] ?? '');
                    $align   = trim($data['align'] ?? 'left');

                    $styleParts = [];
                    if ($size !== '') {
                        $sizeVal = is_numeric($size) ? $size . 'px' : $size;
                        $styleParts[] = 'font-size: ' . htmlspecialchars($sizeVal, ENT_QUOTES);
                    }
                    if ($color !== '') {
                        $styleParts[] = 'color: ' . htmlspecialchars($color, ENT_QUOTES);
                    }
                    if ($padding !== '') {
                        $paddingVal = is_numeric($padding) ? $padding . 'px' : $padding;
                        $styleParts[] = 'padding: ' . htmlspecialchars($paddingVal, ENT_QUOTES);
                    }

                    $styleAttr = !empty($styleParts) ? ' style="' . implode('; ', $styleParts) . '"' : '';
                    $alignClass = in_array($align, ['center', 'right'], true) ? ' pw-icon-block--' . $align : '';

                    $parts[] = '<div class="pw-icon-block' . $alignClass . '">'
                        . '<iconify-icon icon="' . $iconName . '"' . $styleAttr . '></iconify-icon>'
                        . '</div>';
                }
                break;

            default:
                break;
        }

        if (count($parts) > $partsBefore) {
            $lastIndex = count($parts) - 1;

            if ($cssClass || $alignment) {
                $attrs = '';
                if ($cssClass) {
                    $attrs .= ' class="' . htmlspecialchars($cssClass, ENT_QUOTES) . '"';
                }
                if ($alignment) {
                    $attrs .= ' style="text-align:' . $alignment . '"';
                }
                $parts[$lastIndex] = '<div' . $attrs . '>' . $parts[$lastIndex] . '</div>';
            }
            if (class_exists('ExtensionLoader')) {
                $parts[$lastIndex] = ExtensionLoader::applyFilter('renderer.block_html', $parts[$lastIndex], ['block' => $block, 'contextPath' => $contextPath]);
            }
        }
    }

    $html = implode(PHP_EOL, $parts);
    if (str_contains($html, '<iconify-icon')) {
        AssetManager::requireIconify();
    }
    return processExternalLinks($html);
}

/** Renders the content of another page */
function renderPageInclude(string $path, string $contextPath): string {
    static $includeStack = [];

    $path = '/' . ltrim(str_replace(['\\', '..'], ['/', ''], $path), '/');

    // Circular reference protection
    if (in_array($path, $includeStack)) {
        return '<div class="pw-error">Circular include detected: ' . htmlspecialchars($path) . '</div>';
    }

    if (count($includeStack) > 10) {
        return '<div class="pw-error">Maximum include depth reached.</div>';
    }

    $includeStack[] = $path;

    // Resolve full file path
    $pagesDir = getPageDir();
    $targetFile = null;

    if (str_starts_with($path, '/_virtual/')) {
        $virtualName = substr($path, 10);
        $overridePath = $pagesDir . '/_virtual/' . $virtualName . '/page.json';
        $defaultPath  = getVirtualPagesDir() . '/_virtual/' . $virtualName . '/page.json';

        if (file_exists($overridePath)) {
            $targetFile = $overridePath;
        } elseif (file_exists($defaultPath)) {
            $targetFile = $defaultPath;
        }
    } else {
        $currentLang = defined('CURRENT_LANG') ? CURRENT_LANG : '';
        if ($currentLang !== '' && function_exists('getPageFilename')) {
            // Try the localized file first, the fall back to default
            $candidate = realpath($pagesDir . $path . '/' . getPageFilename($currentLang));
            if (!$candidate || !str_starts_with($candidate, $pagesDir)) {
                $candidate = realpath($pagesDir . $path . '/page.json');
            }
        } else {
            $candidate = realpath($pagesDir . $path . '/page.json');
        }
        // Must be inside pagesDir
        if ($candidate && str_starts_with($candidate, $pagesDir)) {
            $targetFile = $candidate;
        }
    }

    $html = '';
    if ($targetFile && file_exists($targetFile)) {
        $data = readJson($targetFile, null);
        if ($data && !empty($data['blocks'])) {
            $html = '<div class="pw-include-container" data-include-path="' . htmlspecialchars($path) . '">' . PHP_EOL;
            $html .= parseBlocksToHtml($data['blocks'], $contextPath);
            $html .= PHP_EOL . '</div>';
        }
    } else {
        $html = '<div class="pw-error"><iconify-icon icon="mdi:alert-circle-outline"></iconify-icon> Page not found: ' . htmlspecialchars($path) . '</div>';
    }

    array_pop($includeStack);
    return $html;
}

/** Renders the content of a snippet page */
function renderSnippet(string $snippetName, string $contextPath): string {
    static $snippetStack = [];

    $snippetName = preg_replace('/[^a-zA-Z0-9_-]/', '', $snippetName);
    if (!$snippetName) return '';

    // Circular reference protection
    if (in_array($snippetName, $snippetStack)) {
        return '<div class="pw-error">Circular snippet include detected: ' . htmlspecialchars($snippetName) . '</div>';
    }

    if (count($snippetStack) > 10) {
        return '<div class="pw-error">Maximum snippet include depth reached.</div>';
    }

    $snippetStack[] = $snippetName;

    // Resolve full file path
    $pagesDir = getPageDir();
    $currentLang = defined('CURRENT_LANG') ? CURRENT_LANG : '';
    if ($currentLang !== '' && function_exists('getPageFilename')) {
        $targetFile = realpath($pagesDir . '/_snippets/' . $snippetName . '/' . getPageFilename($currentLang));
        // Fall back to default if localized snippet does not exist
        if (!$targetFile || !str_starts_with($targetFile, $pagesDir)) {
            $targetFile = realpath($pagesDir . '/_snippets/' . $snippetName . '/page.json');
        }
    } else {
        $targetFile = realpath($pagesDir . '/_snippets/' . $snippetName . '/page.json');
    }

    $html = '';
    // Must be inside pagesDir
    if ($targetFile && str_starts_with($targetFile, $pagesDir)) {
        if (file_exists($targetFile)) {
            $data = readJson($targetFile, null);
            if ($data && !empty($data['blocks'])) {
                $html = '<div class="pw-snippet-container" data-snippet-name="' . htmlspecialchars($snippetName) . '">' . PHP_EOL;
                $html .= parseBlocksToHtml($data['blocks'], $contextPath);
                $html .= PHP_EOL . '</div>';
            }
        }
    } else {
        $html = '<div class="pw-error"><iconify-icon icon="mdi:alert-circle-outline"></iconify-icon> Snippet not found: ' . htmlspecialchars($snippetName) . '</div>';
    }

    array_pop($snippetStack);
    return $html;
}

/** Renders the direct subpages of the start path as cards. */
function renderPageCards(array $data, string $contextPath): string {
    $startPath = sanitizeRelativePath($data['startPath'] ?? '');
    $sort      = in_array($data['sort'] ?? '', ['date_desc', 'date_asc', 'title', 'order'], true) ? $data['sort'] : 'date_desc';
    $tagFilter = mb_strtolower(trim((string) ($data['tag'] ?? '')));
    $columns   = max(1, min(4, (int) ($data['columns'] ?? 2)));
    $perPage   = max(0, (int) ($data['perPage'] ?? 0));
    $show = [
        'image'  => (bool) ($data['showImage'] ?? true),
        'date'   => (bool) ($data['showDate'] ?? true),
        'teaser' => (bool) ($data['showTeaser'] ?? true),
        'button' => (bool) ($data['showButton'] ?? true),
    ];

    $lang = defined('CURRENT_LANG') ? CURRENT_LANG : '';
    $nodes = getCachedPagesTree(getPageDir(), $startPath, $lang);

    // Only published pages, so unfinished drafts never show up
    $nodes = array_values(array_filter($nodes, function ($node) use ($tagFilter) {
        if (empty($node['is_published'])) return false;
        if ($tagFilter === '') return true;
        foreach ($node['tags'] ?? [] as $tag) {
            if (mb_strtolower((string) $tag) === $tagFilter) return true;
        }
        return false;
    }));

    // Tree is already in manual order
    if ($sort === 'title') {
        usort($nodes, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
    } elseif ($sort !== 'order') {
        $direction = $sort === 'date_asc' ? 1 : -1;
        usort($nodes, fn($a, $b) => $direction * ((int) strtotime($a['date'] ?: '@0') <=> (int) strtotime($b['date'] ?: '@0')));
    }

    // Only the first paginated list on a page reacts to ?page=
    $paginate = $perPage > 0 && !empty($data['paginate']) && pageRenderFlags()['page'] === 0;
    $totalPages = $perPage > 0 ? max(1, (int) ceil(count($nodes) / $perPage)) : 1;
    $currentPage = 1;
    if ($paginate) {
        $currentPage = getRequestedResultPage();
        pageRenderFlags(['page' => $currentPage, 'pages' => $totalPages]);
        if ($currentPage > $totalPages) {
            http_response_code(404);
            return '<p class="pw-pagecards-empty">' . htmlspecialchars(__f('pagecards.no_entries')) . '</p>';
        }
    }
    if ($perPage > 0) {
        $nodes = array_slice($nodes, ($currentPage - 1) * $perPage, $perPage);
    }

    if (empty($nodes)) {
        return '<p class="pw-pagecards-empty">' . htmlspecialchars(__f('pagecards.no_entries')) . '</p>';
    }

    $template = getPageCardTemplate();
    $langPrefix = $lang !== '' ? '/' . $lang : '';
    $cards = [];
    foreach ($nodes as $node) {
        $cards[] = renderPageCard($template, buildPageCardData($node, $show, $langPrefix));
    }

    $classes = 'pw-pagecards' . ($show['image'] ? '' : ' pw-pagecards-no-image');
    $html = '<div class="' . $classes . '"' . ($paginate ? ' id="pw-pagecards"' : '') . ' style="--pw-pagecards-columns: ' . $columns . '">'
        . implode('', $cards)
        . '</div>';

    if ($paginate && $totalPages > 1) {
        $html .= renderPageCardsPagination($currentPage, $totalPages, $langPrefix . ($contextPath === '/' ? '' : rtrim($contextPath, '/')));
    }
    return $html;
}

/** Returns the escaped values for one card, fields that are turned off stay empty. */
function buildPageCardData(array $node, array $show, string $langPrefix): array {
    $e = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $timestamp = $node['date'] !== '' ? strtotime($node['date']) : false;

    $image = '';
    if ($show['image'] && $node['image'] !== '') {
        $image = getWebpUrl($node['image']);
        if (str_starts_with($image, '/') && !str_starts_with($image, '//')) {
            $image = BASE_PATH . $image;
        }
    }

    return [
        'title'    => $e($node['name']),
        'url'      => $e(BASE_PATH . $langPrefix . '/' . trim($node['path'], '/')),
        'image'    => $e($image),
        'date'     => $show['date'] && $timestamp ? $e(formatPageCardDate($timestamp)) : '',
        'date_iso' => $timestamp ? $e(date('Y-m-d', $timestamp)) : '',
        'teaser'   => $show['teaser'] ? $e($node['teaser']) : '',
        'button'   => $show['button'] ? $e(__f('pagecards.read_more')) : '',
    ];
}

/** Formats a date with month names from the frontend language. */
function formatPageCardDate(int $timestamp): string {
    $months = array_map('trim', explode(',', __f('pagecards.months')));
    $month = $months[(int) date('n', $timestamp) - 1] ?? date('F', $timestamp);
    return strtr(__f('pagecards.date_format'), [
        '{day}'   => date('j', $timestamp),
        '{month}' => $month,
        '{year}'  => date('Y', $timestamp),
    ]);
}

/** Returns the card template of the active theme or the one of the default theme. */
function getPageCardTemplate(): string {
    $config = getGlobalConfig();
    $themeName = basename($config['current_theme'] ?? 'default');
    $themeFile = __DIR__ . '/../../themes/' . $themeName . '/elements/pagecard.php';
    return file_exists($themeFile) ? $themeFile : __DIR__ . '/../../themes/default/elements/pagecard.php';
}

/** Renders one card with the theme template, $card holds escaped values only. */
function renderPageCard(string $template, array $card): string {
    ob_start();
    include $template;
    return (string) ob_get_clean();
}

/** Renders the page navigation below the cards, with gaps for long ranges. */
function renderPageCardsPagination(int $current, int $total, string $pagePath): string {
    $e = fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $baseUrl = BASE_PATH . ($pagePath !== '' ? $pagePath : '/');
    $url = fn(int $page) => $e($baseUrl . ($page > 1 ? '?page=' . $page : '') . '#pw-pagecards');

    // First, last and the neighbors of the current page
    $pages = array_unique([1, $total, ...range(max(1, $current - 1), min($total, $current + 1))]);
    sort($pages);

    $items = [];
    if ($current > 1) {
        $items[] = '<a class="pw-pagecards-prev" href="' . $url($current - 1) . '" rel="prev" aria-label="' . $e(__f('pagecards.prev')) . '">‹</a>';
    }
    $last = 0;
    foreach ($pages as $page) {
        if ($page - $last > 1) $items[] = '<span class="pw-pagecards-gap">…</span>';
        $items[] = $page === $current
            ? '<span class="pw-pagecards-current" aria-current="page">' . $page . '</span>'
            : '<a href="' . $url($page) . '" aria-label="' . $e(__f('pagecards.page_n', $page)) . '">' . $page . '</a>';
        $last = $page;
    }
    if ($current < $total) {
        $items[] = '<a class="pw-pagecards-next" href="' . $url($current + 1) . '" rel="next" aria-label="' . $e(__f('pagecards.next')) . '">›</a>';
    }

    return '<nav class="pw-pagecards-pagination" aria-label="' . $e(__f('pagecards.pagination')) . '">' . implode('', $items) . '</nav>';
}