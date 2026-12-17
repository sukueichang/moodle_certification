/**
 * Shared expand/collapse for the monthly certification-attempts chart.
 *
 * One singleton for Admin Dashboard, instructor Dashboard, and My courses.
 * Filter changes reload the page, so the default collapsed state returns.
 *
 * Height animation uses measured max-height so expand/collapse stays stable
 * when a CSS grid 0fr transition does not interpolate reliably.
 */
(function () {
    'use strict';

    var PREVIEW = 5;
    var HEIGHT_MS = 480;
    var MAX_STAGGER_MS = 220;
    var STAGGER_MS = 22;

    function prefersReducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function extraRows(panel) {
        return panel.querySelectorAll('.aicc-stat-monthly__more .aicc-stat-bar');
    }

    function setRowMotion(panel, expanded) {
        var rows = extraRows(panel);
        var reduced = prefersReducedMotion();
        var i;
        for (i = 0; i < rows.length; i++) {
            var delay = 0;
            if (expanded && !reduced) {
                delay = Math.min(i * STAGGER_MS, MAX_STAGGER_MS);
            }
            rows[i].style.transitionDelay = delay + 'ms';
            if (expanded) {
                rows[i].classList.add('is-in');
            } else {
                rows[i].classList.remove('is-in');
            }
        }
    }

    function applyMaxHeight(panel, expanded) {
        var more = panel.querySelector('.aicc-stat-monthly__more');
        var inner = panel.querySelector('.aicc-stat-monthly__more-inner');
        if (!more || !inner) {
            return;
        }
        var current = Math.round(more.getBoundingClientRect().height);
        more.style.maxHeight = current + 'px';
        more.offsetHeight;
        if (prefersReducedMotion()) {
            more.style.maxHeight = expanded ? (inner.scrollHeight + 'px') : '0px';
            return;
        }
        more.style.maxHeight = expanded ? (inner.scrollHeight + 'px') : '0px';
    }

    function syncExpandedHeight(panel) {
        if (!panel || !panel.classList.contains('is-expanded')) {
            return;
        }
        var more = panel.querySelector('.aicc-stat-monthly__more');
        var inner = panel.querySelector('.aicc-stat-monthly__more-inner');
        if (more && inner) {
            more.style.maxHeight = inner.scrollHeight + 'px';
        }
    }

    function keepToggleVisible(panel) {
        var btn = panel.querySelector('.aicc-stat-monthly__toggle');
        if (!btn || !panel.getBoundingClientRect) {
            return;
        }
        var viewH = window.innerHeight || document.documentElement.clientHeight;
        var panelRect = panel.getBoundingClientRect();
        var btnRect = btn.getBoundingClientRect();
        var panelFits = panelRect.height <= viewH;
        var panelVisible = panelRect.top >= 0 && panelRect.bottom <= viewH;
        var buttonVisible = btnRect.top >= 0 && btnRect.bottom <= viewH;
        if ((panelFits && panelVisible) || (!panelFits && buttonVisible && panelRect.top >= 0)) {
            return;
        }
        var behavior = prefersReducedMotion() ? 'auto' : 'smooth';
        var target = panelFits ? panel : btn;
        if (target.scrollIntoView) {
            target.scrollIntoView({
                behavior: behavior,
                block: panelFits ? 'nearest' : 'end',
                inline: 'nearest'
            });
        }
    }

    function setExpanded(panel, expanded, userAction) {
        if (!panel) {
            return;
        }
        var btn = panel.querySelector('.aicc-stat-monthly__toggle');
        var more = panel.querySelector('.aicc-stat-monthly__more');
        var label = btn ? btn.querySelector('.aicc-stat-monthly__toggle-label') : null;
        var morelabel = btn ? (btn.getAttribute('data-label-more') || 'Show more') : '';
        var collapselabel = btn ? (btn.getAttribute('data-label-collapse') || 'Collapse') : '';

        if (panel._aiccFoldTimer) {
            window.clearTimeout(panel._aiccFoldTimer);
            panel._aiccFoldTimer = null;
        }

        panel.classList.toggle('is-expanded', !!expanded);
        if (btn) {
            btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }
        if (label) {
            label.textContent = expanded ? collapselabel : morelabel;
        }
        if (more) {
            more.setAttribute('aria-hidden', expanded ? 'false' : 'true');
        }
        setRowMotion(panel, expanded);
        applyMaxHeight(panel, expanded);

        if (!expanded && userAction) {
            var wait = prefersReducedMotion() ? 0 : HEIGHT_MS;
            panel._aiccFoldTimer = window.setTimeout(function () {
                panel._aiccFoldTimer = null;
                if (!panel.classList.contains('is-expanded')) {
                    keepToggleVisible(panel);
                }
            }, wait);
        }
    }

    function toggleFrom(btn) {
        if (!btn || !btn.closest) {
            return false;
        }
        var panel = btn.closest('[data-aicc-monthly-fold="1"]');
        if (!panel) {
            return false;
        }
        setExpanded(panel, !panel.classList.contains('is-expanded'), true);
        return false;
    }

    function preparePanel(panel) {
        if (!panel || panel.getAttribute('data-aicc-monthly-ready') === '1') {
            return;
        }
        var more = panel.querySelector('.aicc-stat-monthly__more');
        if (more) {
            more.style.maxHeight = '0px';
        }
        panel.classList.remove('is-expanded');
        setExpanded(panel, false, false);
        panel.setAttribute('data-aicc-monthly-ready', '1');
    }

    function refresh() {
        var panels = document.querySelectorAll('[data-aicc-monthly-fold="1"]');
        var i;
        for (i = 0; i < panels.length; i++) {
            preparePanel(panels[i]);
            syncExpandedHeight(panels[i]);
        }
    }

    function onClick(e) {
        var btn = e.target && e.target.closest ? e.target.closest('.aicc-stat-monthly__toggle') : null;
        if (!btn) {
            return;
        }
        e.preventDefault();
        toggleFrom(btn);
    }

    function onResize() {
        var panels = document.querySelectorAll('[data-aicc-monthly-fold="1"]');
        var i;
        for (i = 0; i < panels.length; i++) {
            syncExpandedHeight(panels[i]);
        }
    }

    function install() {
        if (window.AICC_STAT_MONTHLY && window.AICC_STAT_MONTHLY.version >= 1
                && window.AICC_STAT_MONTHLY.clickBound === 'delegate') {
            window.AICC_STAT_MONTHLY.refresh();
            return;
        }
        document.addEventListener('click', onClick);
        window.addEventListener('resize', onResize);
        window.AICC_STAT_MONTHLY = {
            version: 1,
            clickBound: 'delegate',
            preview: PREVIEW,
            refresh: refresh,
            toggleFrom: toggleFrom,
            setExpanded: setExpanded
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', refresh);
        } else {
            refresh();
        }
    }

    install();
})();
