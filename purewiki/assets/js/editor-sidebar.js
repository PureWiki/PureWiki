/**
 * PureWiki - Editor Sidebar
 *
 * Block overview for the editor.
 *
 * @package   PureWiki
 * @author    Oliver Weinhold <oliverweinhold.de>
 * @copyright (c) 2026 by Oliver Weinhold
 * @license   GNU AGPLv3
 */

const EDITOR_SIDEBAR_STORAGE_KEY = 'pw-editor-sidebar-open';

// Block data keys that work as preview text, first match wins
const EDITOR_SIDEBAR_CODE_KEYS = ['code', 'html', 'markdown', 'math'];
const EDITOR_SIDEBAR_TEXT_KEYS = ['header', 'title', 'text', 'caption', 'snippetName', 'pagePath', 'startPath', 'icon'];

let editorSidebarBlocks = {};
let editorSidebarActiveId = null;
let editorSidebarHtml = '';
const editorSidebarCollapsed = new Set();

/** Checks if sidebar is open */
function isEditorSidebarOpen() {
    return document.getElementById('pw-editor-sidebar')?.classList.contains('pw-show') || false;
}

/** Strips HTML tags and extra whitespace */
function getEditorSidebarText(html) {
    const doc = new DOMParser().parseFromString(String(html ?? ''), 'text/html');
    return doc.body.textContent.replace(/\s+/g, ' ').trim();
}

/**
 * Returns short preview text for a block
 * @param {string} type Block type
 * @param {Object} data Saved block data
 * @returns {string} Plain text, empty if nothing to show
 */
function getEditorSidebarPreview(type, data) {
    if (type === 'list') {
        const item = data.items?.[0];
        return getEditorSidebarText(item?.content ?? item);
    }
    if (type === 'table') return getEditorSidebarText((data.content?.[0] || []).join(' | '));
    if (type === 'accordion') return (data.items || []).map(item => item.title).filter(Boolean).join(', ');
    if (type === 'grid') return __('editor.sidebar_grid_cells', (data.cells || []).length);
    if (type === 'block') {
        const child = data.blocks?.[0];
        return child ? getEditorSidebarPreview(child.type, child.data || {}) : '';
    }

    const isFilled = key => typeof data[key] === 'string' && data[key].trim() !== '';

    const codeKey = EDITOR_SIDEBAR_CODE_KEYS.find(isFilled);
    if (codeKey) return data[codeKey].trim().split('\n')[0];

    const textKey = EDITOR_SIDEBAR_TEXT_KEYS.find(isFilled);
    if (textKey) return getEditorSidebarText(data[textKey]);

    // Only filename for images and videos
    return isFilled('url') ? data.url.split('/').pop() : '';
}

/** Returns icon and translated name for each block type */
function getEditorSidebarTools() {
    const toolNames = window.PW_EDITOR_I18N_CONFIG?.messages.toolNames || {};
    const tools = {};

    currentEditorJsInstance.tools.getBlockTools().forEach(tool => {
        // tool.toolbox is empty for blocks hidden in the settings
        const toolbox = [tool.constructable.toolbox].flat()[0] || {};
        tools[tool.name] = { icon: toolbox.icon || '', label: toolNames[toolbox.title] || toolbox.title || tool.name };
    });

    // Both have one toolbox entry per style or level
    if (tools.list) tools.list.label = __('editor.tool_list');
    if (tools.header) tools.header.label = __('editor.tool_heading');

    return tools;
}

/** Returns all top level blocks with its depth below headings */
function getEditorSidebarItems() {
    const { blocks } = currentEditorJsInstance;
    const items = [];
    const parents = [];

    for (let i = 0; i < blocks.getBlocksCount(); i++) {
        const { id, name } = blocks.getBlockByIndex(i);
        const saved = editorSidebarBlocks[id];
        const level = name === 'header' ? (saved?.data?.level || 2) : 0;

        if (level) {
            while (parents.length && parents[parents.length - 1].level >= level) parents.pop();
        }

        const item = {
            id,
            type: name,
            level,
            depth: parents.length,
            preview: saved ? getEditorSidebarPreview(name, saved.data || {}).slice(0, 120) : '',
            hidden: saved?.tunes?.hiddenBlockTune?.hidden === true,
            hasChildren: false,
            visible: parents.every(parent => !editorSidebarCollapsed.has(parent.id))
        };

        if (parents.length) parents[parents.length - 1].hasChildren = true;
        if (level) parents.push(item);
        items.push(item);
    }

    return items;
}

/** Renders block list */
function renderEditorSidebar() {
    const list = document.getElementById('pw-editor-sidebar-list');
    if (!list || !currentEditorJsInstance) return;

    const tools = getEditorSidebarTools();
    const items = getEditorSidebarItems().filter(item => item.visible);

    const html = items.map(item => {
        const tool = tools[item.type] || { icon: '', label: item.type };
        const isCollapsed = editorSidebarCollapsed.has(item.id);
        const toggleLabel = __(isCollapsed ? 'editor.sidebar_expand' : 'editor.sidebar_collapse');
        const nodeClass = 'pw-tree-node' + (item.hasChildren ? ' pw-has-children' : '') + (isCollapsed ? '' : ' pw-expanded');
        const itemClass = 'pw-tree-item' + (item.level ? ' pw-editor-sidebar-heading' : '') + (item.hidden ? ' pw-editor-sidebar-hidden' : '');

        return `
            <li class="${nodeClass}">
                <div class="${itemClass}" data-block-id="${escapeHtml(item.id)}" style="--pw-editor-sidebar-depth: ${item.depth}">
                    <button type="button" class="pw-tree-toggle" aria-expanded="${!isCollapsed}" title="${escapeHtml(toggleLabel)}" aria-label="${escapeHtml(toggleLabel)}"></button>
                    <button type="button" class="pw-editor-sidebar-jump" title="${escapeHtml(tool.label)}">
                        <span class="pw-editor-sidebar-icon">${item.level ? 'H' + Number(item.level) : tool.icon}</span>
                        <span class="pw-editor-sidebar-text${item.preview ? '' : ' pw-editor-sidebar-empty'}">${escapeHtml(item.preview || tool.label)}</span>
                        ${item.hidden ? `<iconify-icon icon="mdi:eye-off-outline" title="${escapeHtml(__('plugins.hidden_block'))}"></iconify-icon>` : ''}
                    </button>
                </div>
            </li>`;
    }).join('');

    // Skip unchanged list, otherwise it loses focus on every auto save
    if (html !== editorSidebarHtml) {
        editorSidebarHtml = html;
        list.innerHTML = html;
    }
    markActiveEditorSidebarItem();
}

/** Marks block that has the focus */
function markActiveEditorSidebarItem() {
    document.querySelectorAll('#pw-editor-sidebar-list .pw-tree-item').forEach(item => {
        const isActive = item.dataset.blockId === editorSidebarActiveId;
        item.classList.toggle('pw-tree-active', isActive);
        if (isActive) item.scrollIntoView({ block: 'nearest' });
    });
}

/**
 * Updates block list with saved editor data
 * @param {Array} blocks Output of the Editor.js save()
 */
function updateEditorSidebar(blocks) {
    if (!isEditorSidebarOpen()) return;

    // Empty blocks are missing in output, so match by id instead of index
    editorSidebarBlocks = Object.fromEntries((blocks || []).map(block => [block.id, block]));
    renderEditorSidebar();
}

/** Reads blocks from editor and updates the list */
async function refreshEditorSidebar() {
    if (!isEditorSidebarOpen() || !currentEditorJsInstance) return;

    const outputData = await currentEditorJsInstance.save();
    updateEditorSidebar(outputData?.blocks);
}

/** Scrolls to block and highlight it */
function jumpToEditorBlock(blockId) {
    const holder = currentEditorJsInstance?.blocks.getById(blockId)?.holder;
    if (!holder) return;

    editorSidebarActiveId = blockId;
    markActiveEditorSidebarItem();

    holder.scrollIntoView({ behavior: 'smooth', block: 'start' });
    holder.animate([{ backgroundColor: 'var(--pw-tree-active-bg)' }, { backgroundColor: 'transparent' }], { duration: 1500, easing: 'ease-in' });
}

/** Open or close the sidebar */
function toggleEditorSidebar(show) {
    document.getElementById('pw-editor-sidebar').classList.toggle('pw-show', show);
    document.getElementById('pw-btn-editor-sidebar').setAttribute('aria-expanded', show);
    refreshEditorSidebar();
}

/** Initializes sidebar bindings */
function initEditorSidebar() {
    toggleEditorSidebar(localStorage.getItem(EDITOR_SIDEBAR_STORAGE_KEY) === 'true');

    document.getElementById('pw-btn-editor-sidebar').addEventListener('click', () => {
        const show = !isEditorSidebarOpen();
        toggleEditorSidebar(show);
        localStorage.setItem(EDITOR_SIDEBAR_STORAGE_KEY, show ? 'true' : 'false');
    });

    document.getElementById('pw-editor-sidebar-list').addEventListener('click', (e) => {
        const blockId = e.target.closest('.pw-tree-item')?.dataset.blockId;
        if (!blockId) return;

        if (e.target.closest('.pw-tree-toggle')) {
            if (!editorSidebarCollapsed.delete(blockId)) editorSidebarCollapsed.add(blockId);
            renderEditorSidebar();
            document.querySelector(`[data-block-id="${CSS.escape(blockId)}"] .pw-tree-toggle`)?.focus();
        } else {
            jumpToEditorBlock(blockId);
        }
    });

    // Nested editors have their own blocks so look for the outermost one
    document.getElementById('pw-editorjs').addEventListener('focusin', (e) => {
        let block = e.target.closest('.ce-block');
        while (block?.parentElement.closest('.ce-block')) block = block.parentElement.closest('.ce-block');
        if (!block || block.dataset.id === editorSidebarActiveId) return;

        editorSidebarActiveId = block.dataset.id;
        if (isEditorSidebarOpen()) markActiveEditorSidebarItem();
    });
}

document.addEventListener('DOMContentLoaded', initEditorSidebar);
