/**
 * AICC dashboard shell — collapsible left nav (full page + home injection).
 *
 * Uses document-level event delegation so the toggle works on first paint even when:
 * - Moodle loads this file before/after shell HTML
 * - Home injection moves the shell into #region-main after bind time
 * - The script is included more than once (requires->js + home <script src>)
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'aicc_dash_shell_collapsed';
    var ROOT = window;

    function readStoredCollapsed() {
        try {
            var stored = ROOT.localStorage.getItem(STORAGE_KEY);
            if (stored === '1' || stored === '0') {
                return stored === '1';
            }
        } catch (e) {
            // Ignore storage failures.
        }
        return null;
    }

    function readInitialCollapsed(shell) {
        var stored = readStoredCollapsed();
        if (stored !== null) {
            return stored;
        }
        return shell.getAttribute('data-collapsed-default') === '1';
    }

    function findToggle(shell) {
        if (!shell) {
            return null;
        }
        return shell.querySelector('.aicc-shell__toggle') || null;
    }

    function applyCollapsed(shell, toggle, collapsed) {
        if (!shell) {
            return;
        }
        if (collapsed) {
            shell.classList.add('is-collapsed');
        } else {
            shell.classList.remove('is-collapsed');
        }
        var btn = toggle || findToggle(shell);
        if (btn) {
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            var label = collapsed
                ? (btn.getAttribute('data-label-expand') || 'Expand')
                : (btn.getAttribute('data-label-collapse') || 'Collapse');
            // Prefer updating a dedicated label node when present; keep icon/children intact.
            var labelnode = btn.querySelector('.aicc-shell__toggle-label');
            if (labelnode) {
                labelnode.textContent = label;
            } else {
                btn.textContent = label;
            }
        }
        try {
            ROOT.localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
        } catch (e) {
            // Ignore storage failures.
        }
    }

    function syncShell(shell) {
        if (!shell || !shell.classList.contains('aicc-shell')) {
            return;
        }
        applyCollapsed(shell, findToggle(shell), readInitialCollapsed(shell));
    }

    function syncAll() {
        var shells = document.querySelectorAll('.aicc-shell');
        for (var i = 0; i < shells.length; i++) {
            syncShell(shells[i]);
        }
    }

    function onToggleClick(e) {
        var toggle = e.target.closest ? e.target.closest('.aicc-shell__toggle') : null;
        if (!toggle) {
            return;
        }
        var shell = toggle.closest ? toggle.closest('.aicc-shell') : null;
        if (!shell) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        applyCollapsed(shell, toggle, !shell.classList.contains('is-collapsed'));
    }

    function boot() {
        var api = ROOT.AICC_DASH_SHELL;
        if (api && api.bound) {
            // Script evaluated again (home inject + page requires): refresh state only.
            api.refresh();
            return;
        }

        api = {
            bound: true,
            refresh: syncAll,
            apply: function (collapsed) {
                var shells = document.querySelectorAll('.aicc-shell');
                for (var i = 0; i < shells.length; i++) {
                    applyCollapsed(shells[i], findToggle(shells[i]), !!collapsed);
                }
            }
        };
        ROOT.AICC_DASH_SHELL = api;

        // Capture phase: win over other stopPropagation handlers; works before/after DOM moves.
        document.addEventListener('click', onToggleClick, true);

        var ready = function () {
            syncAll();
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', ready);
        } else {
            ready();
        }

        // Home injection / late Moodle region moves: observe for new shells.
        if (typeof MutationObserver === 'function') {
            var obs = new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    var nodes = mutations[i].addedNodes;
                    for (var j = 0; j < nodes.length; j++) {
                        var n = nodes[j];
                        if (!n || n.nodeType !== 1) {
                            continue;
                        }
                        if (n.classList && n.classList.contains('aicc-shell')) {
                            syncShell(n);
                        } else if (n.querySelectorAll) {
                            var found = n.querySelectorAll('.aicc-shell');
                            for (var k = 0; k < found.length; k++) {
                                syncShell(found[k]);
                            }
                        }
                    }
                }
            });
            obs.observe(document.documentElement, {childList: true, subtree: true});
        }

        // Final safety net for slow theme/layout injection (delegation already handles clicks).
        setTimeout(syncAll, 0);
        setTimeout(syncAll, 400);
    }

    boot();
})();
