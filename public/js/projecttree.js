/**
 * Project Tree plugin for GLPI - MIT License, see LICENSE file.
 *
 * Served as a static file (add_javascript hook) instead of inline scripts,
 * so it complies with GLPI's Content Security Policy on every GLPI 11.0.x.
 * Listeners are delegated and trees found with a MutationObserver: the
 * "Project tree" tab of a project is loaded by AJAX after this runs.
 */

/* global CFG_GLPI */

(() => {
    const STORAGE_PREFIX = 'glpi.projecttree.';
    const TREE = '[data-projecttree]';

    // Case and accent insensitive search
    const normalize = (text) => (text || '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();

    // Rows closed by hand while a search keeps them open (forgotten when the search changes)
    const closedInSearch = new WeakMap();
    const closedSet = (tree) => {
        if (!closedInSearch.has(tree)) {
            closedInSearch.set(tree, new Set());
        }
        return closedInSearch.get(tree);
    };

    const rowsOf = (tree) => Array.from(tree.querySelectorAll('tbody tr[data-id]'));

    const storageKey = (tree) => (tree.dataset.projecttreeStorage
        ? STORAGE_PREFIX + tree.dataset.projecttreeStorage
        : null);

    // Expanded projects and switch state, remembered by the browser (full page only)
    const save = (tree) => {
        const key = storageKey(tree);
        if (key === null) {
            return;
        }
        const expanded = rowsOf(tree)
            .filter((row) => row.dataset.expanded === '1')
            .map((row) => row.dataset.id);
        const hideFinished = tree.querySelector('[data-projecttree-hide-finished]')?.checked ?? false;
        try {
            window.localStorage.setItem(key, JSON.stringify({ expanded, hideFinished }));
        } catch (e) {
            // Private mode or storage full: the tree still works, it just does not remember
        }
    };

    const restore = (tree) => {
        const key = storageKey(tree);
        if (key === null) {
            return;
        }
        let state = null;
        try {
            state = JSON.parse(window.localStorage.getItem(key) || 'null');
        } catch (e) {
            state = null;
        }
        if (state === null || typeof state !== 'object') {
            return;
        }
        if (Array.isArray(state.expanded)) {
            const expanded = new Set(state.expanded.map(String));
            rowsOf(tree).forEach((row) => {
                row.dataset.expanded = expanded.has(row.dataset.id) ? '1' : '0';
            });
        }
        const hideFinished = tree.querySelector('[data-projecttree-hide-finished]');
        if (hideFinished) {
            hideFinished.checked = state.hideFinished === true;
        }
    };

    /**
     * Shows the rows that should be seen:
     * - a project matching the search (and the "hide finished" switch) is shown,
     *   with all its ancestors opened so that it can be found in the tree;
     * - the subprojects of a matching project follow its open/closed state;
     * - otherwise a row is shown when its parent is shown and open.
     */
    const render = (tree) => {
        const rows = rowsOf(tree);
        const query = normalize(tree.querySelector('[data-projecttree-search]')?.value.trim());
        const hideFinished = tree.querySelector('[data-projecttree-hide-finished]')?.checked ?? false;
        const filtering = query !== '';

        const passes = (row) => !(hideFinished && row.dataset.finished === '1');
        const matches = (row) => passes(row) && (!filtering || normalize(row.dataset.search).includes(query));

        // Bottom-up (rows are depth first, so reverse order = children first):
        // which rows match, and which have a matching descendant
        const selfMatch = new Map();
        const hasMatchBelow = new Set();
        for (let i = rows.length - 1; i >= 0; i--) {
            const row = rows[i];
            const match = matches(row);
            selfMatch.set(row.dataset.id, match);
            if ((match || hasMatchBelow.has(row.dataset.id)) && row.dataset.parent !== '0') {
                hasMatchBelow.add(row.dataset.parent);
            }
        }

        // Top-down
        const shown = new Map();
        const open = new Map();
        const inMatch = new Map(); // a matching project or one of its subprojects
        let visibleCount = 0;
        rows.forEach((row) => {
            const id = row.dataset.id;
            const parent = row.dataset.parent;
            const isRoot = parent === '0' || !shown.has(parent);
            const match = selfMatch.get(id);
            const underMatch = filtering && !isRoot && inMatch.get(parent) === true;

            let visible = match || hasMatchBelow.has(id) || (underMatch && passes(row));
            if (visible && !isRoot) {
                visible = shown.get(parent) === true && open.get(parent) === true;
            }

            const forced = filtering && hasMatchBelow.has(id) && !closedSet(tree).has(id);
            const isOpen = row.dataset.expanded === '1' || forced;
            row.dataset.forced = forced ? '1' : '0';
            shown.set(id, visible);
            open.set(id, isOpen);
            inMatch.set(id, filtering && (match || underMatch));

            row.classList.toggle('d-none', !visible);
            row.classList.toggle('projecttree-match', filtering && match);
            // Kept only to show where a matching subproject is
            row.classList.toggle('projecttree-context', visible && !match && !underMatch);
            row.dataset.open = isOpen ? '1' : '0';
            row.querySelector('[data-projecttree-toggle]')?.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            if (visible) {
                visibleCount++;
            }
        });

        tree.querySelector('.projecttree-no-match')?.classList.toggle('d-none', visibleCount > 0 || rows.length === 0);
    };

    const init = (tree) => {
        if (tree.dataset.projecttreeReady === '1') {
            return;
        }
        tree.dataset.projecttreeReady = '1';
        // Status and priority colours: set through the CSSOM, not a style
        // attribute, so no 'unsafe-inline' style is needed (checked server side too)
        tree.querySelectorAll('[data-projecttree-color]').forEach((dot) => {
            const color = dot.dataset.projecttreeColor;
            if (/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(color)) {
                dot.style.backgroundColor = color;
            }
        });
        restore(tree);
        render(tree);
    };

    const initAll = (root = document) => {
        root.querySelectorAll(TREE).forEach(init);
    };

    // Rows below a row (its whole branch)
    const branchOf = (row) => {
        const depth = Number(row.dataset.depth);
        const branch = [];
        for (let next = row.nextElementSibling; next && next.dataset.id; next = next.nextElementSibling) {
            if (Number(next.dataset.depth) <= depth) {
                break;
            }
            branch.push(next);
        }
        return branch;
    };

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const tree = target?.closest(TREE);
        if (!tree) {
            return;
        }

        const toggle = target.closest('[data-projecttree-toggle]');
        if (toggle) {
            const row = toggle.closest('tr');
            const expand = row.dataset.open !== '1';
            // Opened by the search: close it for this search only, the saved state is kept
            if (row.dataset.forced === '1') {
                closedSet(tree).add(row.dataset.id);
                render(tree);
                return;
            }
            closedSet(tree).delete(row.dataset.id);
            row.dataset.expanded = expand ? '1' : '0';
            // Shift+click: the same for the whole branch
            if (event.shiftKey) {
                branchOf(row)
                    .filter((child) => child.dataset.children !== '0')
                    .forEach((child) => { child.dataset.expanded = expand ? '1' : '0'; });
            }
            render(tree);
            save(tree);
            return;
        }

        const all = target.closest('[data-projecttree-expand-all], [data-projecttree-collapse-all]');
        if (all) {
            const expand = all.hasAttribute('data-projecttree-expand-all');
            rowsOf(tree).forEach((row) => {
                row.dataset.expanded = expand && row.dataset.children !== '0' ? '1' : '0';
            });
            render(tree);
            save(tree);
        }
    });

    // PDF: what is shown on screen. All rows shown -> whole tree (short URL)
    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('[data-projecttree-pdf]') : null;
        const tree = link?.closest(TREE);
        if (!link || !tree) {
            return;
        }
        const rows = rowsOf(tree);
        const shown = rows.filter((row) => !row.classList.contains('d-none')).map((row) => row.dataset.id);
        const url = new URL(link.href, window.location.href);
        // The tab of a project holds only its family: always send its rows
        if (shown.length < rows.length || tree.classList.contains('projecttree-compact')) {
            url.searchParams.set('ids', shown.join(','));
        }
        event.preventDefault();
        window.open(url.toString(), '_blank', 'noopener');
    });

    document.addEventListener('input', (event) => {
        const target = event.target;
        if (target instanceof HTMLInputElement && target.matches('[data-projecttree-search]')) {
            const tree = target.closest(TREE);
            closedSet(tree).clear();
            render(tree);
        }
    });

    document.addEventListener('change', (event) => {
        const target = event.target;
        if (target instanceof HTMLInputElement && target.matches('[data-projecttree-hide-finished]')) {
            const tree = target.closest(TREE);
            render(tree);
            save(tree);
        }
    });

    // Escape in the search box clears it
    document.addEventListener('keydown', (event) => {
        const target = event.target;
        if (event.key === 'Escape' && target instanceof HTMLInputElement && target.matches('[data-projecttree-search]') && target.value !== '') {
            target.value = '';
            const tree = target.closest(TREE);
            closedSet(tree).clear();
            render(tree);
        }
    });

    // "Tree view" button on GLPI's own project list
    const addListButton = () => {
        if (!/\/front\/project\.php$/.test(window.location.pathname) || document.querySelector('.projecttree-list-button')) {
            return;
        }
        const rootDoc = (typeof CFG_GLPI !== 'undefined' && CFG_GLPI.root_doc) ? CFG_GLPI.root_doc : '';
        const spanish = (document.documentElement.lang || '').toLowerCase().startsWith('es');

        const link = document.createElement('a');
        link.className = 'btn btn-sm btn-outline-secondary projecttree-list-button';
        link.href = `${rootDoc}/plugins/projecttree/front/projecttree.php`;
        const icon = document.createElement('i');
        icon.className = 'ti ti-sitemap me-1';
        link.append(icon, document.createTextNode(spanish ? 'Vista en árbol' : 'Tree view'));

        const bar = document.createElement('div');
        bar.className = 'd-flex justify-content-end mb-2 projecttree-list-bar';
        bar.append(link);

        const anchor = document.querySelector('.search-container, .search-form-container, form[name^="searchform"]');
        if (anchor) {
            anchor.before(bar);
        } else {
            document.querySelector('main, #page')?.prepend(bar);
        }
    };

    const start = () => {
        initAll();
        addListButton();
        new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.addedNodes.forEach((node) => {
                    if (node instanceof Element) {
                        if (node.matches(TREE)) {
                            init(node);
                        }
                        initAll(node);
                    }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
