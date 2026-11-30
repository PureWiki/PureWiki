/**
 * PureWiki - Editor Block Sanitizer
 *
 * Removes unsafe HTML from saved blocks before they are loaded in Editor.js.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

// Blocks that show their text as HTML in the editor
const HTML_TEXT_BLOCKS = ['paragraph', 'header', 'list', 'table', 'callout'];

// Same tags as in sanitizeInlineHtml() in parser.php
const ALLOWED_INLINE_TAGS = ['b', 'strong', 'i', 'em', 'u', 's', 'del', 'sub', 'sup', 'br', 'code', 'mark', 'span', 'a', 'iconify-icon'];

/** Checks if value is a valid icon name */
function isValidIconName(icon) {
    return typeof icon === 'string' && /^[a-zA-Z0-9_\-:]+$/.test(icon);
}

/** Checks if link is relative or uses http, https, mailto or tel */
function isSafeLink(url) {
    try {
        return ['http:', 'https:', 'mailto:', 'tel:'].includes(new URL(url, window.location.origin).protocol);
    } catch (e) {
        return false;
    }
}

/** Checks if attribute is allowed for this tag */
function isAllowedAttribute(tag, name, value) {
    if (name === 'class' || name.startsWith('data-')) return true;
    if (tag === 'a') return ['target', 'rel'].includes(name) || (name === 'href' && isSafeLink(value));
    if (tag === 'iconify-icon') return name === 'style' || (name === 'icon' && isValidIconName(value));
    return false;
}

/** Removes tags and attributes that are not allowed */
function cleanChildNodes(parent) {
    [...parent.childNodes].forEach(node => {
        if (node.nodeType === Node.TEXT_NODE) return;
        if (node.nodeType !== Node.ELEMENT_NODE) {
            node.remove();
            return;
        }

        cleanChildNodes(node);
        if (!(node instanceof HTMLElement) || !ALLOWED_INLINE_TAGS.includes(node.localName)) {
            node.replaceWith(...node.childNodes);
            return;
        }
        [...node.attributes].forEach(attr => {
            if (!isAllowedAttribute(node.localName, attr.name, attr.value)) node.removeAttributeNode(attr);
        });
    });
}

/** Returns inline HTML with allowed tags and attributes only */
function sanitizeInlineHtml(html) {
    if (!html.includes('<')) return html;

    // Scripts and images in a template are not loaded
    const template = document.createElement('template');
    template.innerHTML = html;

    // Fields can override properties of their form
    template.content.querySelectorAll('form').forEach(form => Element.prototype.remove.call(form));
    cleanChildNodes(template.content);
    return template.innerHTML;
}

/** Sanitizes all texts in a value, including nested lists and table cells */
function sanitizeTexts(value) {
    if (typeof value === 'string') return sanitizeInlineHtml(value);
    if (Array.isArray(value)) return value.map(sanitizeTexts);
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([key, val]) => [key, sanitizeTexts(val)]));
    }
    return value;
}

/**
 * Sanitizes saved blocks, including blocks nested in other blocks
 * @param {*} value Blocks or part of them
 * @returns {*} Sanitized copy
 */
function sanitizeBlocks(value) {
    if (Array.isArray(value)) return value.map(sanitizeBlocks);
    if (!value || typeof value !== 'object') return value;

    const result = Object.fromEntries(Object.entries(value).map(([key, val]) => [key, sanitizeBlocks(val)]));
    if (!result.data || typeof result.data !== 'object') return result;

    if (HTML_TEXT_BLOCKS.includes(result.type)) {
        result.data = sanitizeTexts(result.data);
    }
    if (['icon', 'callout'].includes(result.type) && result.data.icon && !isValidIconName(result.data.icon)) {
        result.data.icon = '';
    }
    return result;
}
