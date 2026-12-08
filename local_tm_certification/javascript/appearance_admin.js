/**
 * AICC appearance admin — tabs, slider sync, live preview, dirty state.
 * Preview-only; does not persist until Apply is submitted.
 */
(function () {
    'use strict';

    function ready(fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    function $(id) {
        return document.getElementById(id);
    }

    function val(id, fallback) {
        var el = $(id);
        if (!el) {
            return fallback;
        }
        if (el.type === 'checkbox') {
            return el.checked ? '1' : '0';
        }
        return el.value || fallback;
    }

    function shade(hex, ratio) {
        hex = (hex || '').replace('#', '');
        if (hex.length === 3) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        }
        if (hex.length !== 6) {
            return '#003d52';
        }
        var r = parseInt(hex.slice(0, 2), 16);
        var g = parseInt(hex.slice(2, 4), 16);
        var b = parseInt(hex.slice(4, 6), 16);
        r = Math.max(0, Math.min(255, Math.round(r + 255 * ratio)));
        g = Math.max(0, Math.min(255, Math.round(g + 255 * ratio)));
        b = Math.max(0, Math.min(255, Math.round(b + 255 * ratio)));
        return '#' + [r, g, b].map(function (n) {
            var s = n.toString(16);
            return s.length === 1 ? '0' + s : s;
        }).join('');
    }

    function parseJsonAttr(el, name, fallback) {
        if (!el) {
            return fallback;
        }
        try {
            return JSON.parse(el.getAttribute(name) || '');
        } catch (e) {
            return fallback;
        }
    }

    function nearestWeight(n, weights) {
        if (!weights || !weights.length) {
            return n;
        }
        var best = weights[0];
        var bestDist = Math.abs(n - best);
        for (var i = 1; i < weights.length; i++) {
            var d = Math.abs(n - weights[i]);
            if (d < bestDist) {
                best = weights[i];
                bestDist = d;
            }
        }
        return best;
    }

    function collectFormState(form) {
        var data = {};
        if (!form) {
            return data;
        }
        var els = form.querySelectorAll('input, select, textarea');
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (!el.name || el.type === 'hidden') {
                continue;
            }
            if (el.type === 'checkbox') {
                data[el.name] = el.checked ? 1 : 0;
            } else if (el.type === 'range') {
                continue;
            } else {
                data[el.name] = el.value;
            }
        }
        return data;
    }

    function normalizeSaved(saved) {
        var out = {};
        Object.keys(saved || {}).forEach(function (k) {
            var v = saved[k];
            if (typeof v === 'boolean') {
                out[k] = v ? 1 : 0;
            } else if (typeof v === 'number') {
                out[k] = String(v);
            } else {
                out[k] = v === null || v === undefined ? '' : String(v);
            }
        });
        // Checkboxes absent from form state when unchecked.
        if (out.sidebar_collapsed_default === undefined) {
            out.sidebar_collapsed_default = '0';
        }
        if (out.motion_enabled === undefined) {
            out.motion_enabled = '0';
        }
        if (out.dash_certs_enabled === undefined) {
            out.dash_certs_enabled = '0';
        }
        return out;
    }

    function isDirty(form, saved) {
        var cur = collectFormState(form);
        var base = normalizeSaved(saved);
        var watch = [
            'font_zh', 'font_en', 'font_num', 'font_mono',
            'font_size_base', 'font_weight_body', 'font_weight_bold',
            'color_primary', 'color_primary_mid', 'color_accent', 'color_frame',
            'color_work', 'color_ink', 'color_muted',
            'sidebar_width', 'sidebar_collapsed_default', 'content_max_width',
            'radius', 'shadow', 'density', 'motion_enabled', 'motion_ms',
            'brand_mark', 'brand_sub', 'brand_eyebrow',
            'dash_certs_enabled', 'dash_certs_thumb_width'
        ];
        for (var i = 0; i < watch.length; i++) {
            var k = watch[i];
            var a = cur.hasOwnProperty(k) ? String(cur[k]) : '0';
            if (k !== 'sidebar_collapsed_default' && k !== 'motion_enabled'
                    && k !== 'dash_certs_enabled' && !cur.hasOwnProperty(k)) {
                a = '';
            }
            var b = base.hasOwnProperty(k) ? String(base[k]) : '';
            if (k.indexOf('color_') === 0) {
                a = a.toLowerCase();
                b = b.toLowerCase();
            }
            if (a !== b) {
                return true;
            }
        }
        return false;
    }

    function setDirty(on) {
        var badge = $('aicc-appearance-dirty');
        if (!badge) {
            return;
        }
        if (on) {
            badge.classList.add('is-on');
        } else {
            badge.classList.remove('is-on');
        }
    }

    function syncPair(from, to) {
        if (!from || !to) {
            return;
        }
        to.value = from.value;
    }

    function applyWeightLimits(catalog, familySelectId, weightNumId, weightRangeId) {
        var famEl = $(familySelectId);
        var numEl = $(weightNumId);
        var rangeEl = $(weightRangeId);
        if (!famEl || !numEl || !catalog || !catalog.families) {
            return;
        }
        var fam = famEl.value;
        var meta = catalog.families[fam] || {weights: [400, 500, 700]};
        var weights = meta.weights || [400, 500, 700];
        var min = weights[0];
        var max = weights[weights.length - 1];
        numEl.min = min;
        numEl.max = max;
        numEl.step = 100;
        if (rangeEl) {
            rangeEl.min = min;
            rangeEl.max = max;
            rangeEl.step = 100;
        }
        var snapped = nearestWeight(parseInt(numEl.value, 10) || min, weights);
        numEl.value = snapped;
        if (rangeEl) {
            rangeEl.value = snapped;
        }
        numEl.setAttribute('data-allowed-weights', weights.join(','));
    }

    function applyPreview(catalog) {
        var preview = $('aicc-appearance-preview');
        var scope = $('aicc-appearance-admin');
        if (!preview || !scope) {
            return;
        }
        var primary = val('ap_color_primary', '#005f7e');
        var mid = val('ap_color_primary_mid', '#0a7a9c');
        var accent = val('ap_color_accent', '#74b42a');
        var frame = val('ap_color_frame', '#0b1c24');
        var work = val('ap_color_work', '#e4eaee');
        var ink = val('ap_color_ink', '#102028');
        var muted = val('ap_color_muted', '#4f646e');
        var width = val('ap_sidebar_width', '248');
        var radius = val('ap_radius', '10');
        var size = val('ap_font_size_base', '16');
        var motionOn = val('ap_motion_enabled', '1') === '1';
        var motionMs = val('ap_motion_ms', '320');
        var shadow = val('ap_shadow', 'medium');
        var density = val('ap_density', 'comfortable');
        var fontZh = val('ap_font_zh', 'Noto Sans TC');
        var fontEn = val('ap_font_en', 'Geist');
        var fontNum = val('ap_font_num', 'Geist');
        var fontMono = val('ap_font_mono', 'Geist Mono');
        var fwBody = val('ap_font_weight_body', '400');
        var fwBold = val('ap_font_weight_bold', '700');
        var maxw = val('ap_content_max_width', '0');
        var collapsed = val('ap_sidebar_collapsed_default', '0') === '1';
        var certsOn = val('ap_dash_certs_enabled', '1') === '1';
        var certThumb = val('ap_dash_certs_thumb_width', '220');

        var shadowCss = '0 12px 32px rgba(8,24,32,.2)';
        if (shadow === 'none') {
            shadowCss = 'none';
        } else if (shadow === 'soft') {
            shadowCss = '0 6px 18px rgba(8,24,32,.12)';
        }

        var map = {
            '--aicc-blue': primary,
            '--aicc-blue-mid': mid,
            '--aicc-blue-deep': shade(primary, -0.25),
            '--aicc-green': accent,
            '--aicc-frame': frame,
            '--aicc-work': work,
            '--aicc-ink': ink,
            '--aicc-muted': muted,
            '--aicc-nav-w': width + 'px',
            '--aicc-radius': radius + 'px',
            '--aicc-shadow': shadowCss,
            '--aicc-pad': density === 'compact' ? '12px' : '16px',
            '--aicc-motion': motionOn ? (motionMs + 'ms') : '0ms',
            '--aicc-content-max': (parseInt(maxw, 10) > 0) ? (maxw + 'px') : 'none',
            '--aicc-font-size': size + 'px',
            '--aicc-fw-body': fwBody,
            '--aicc-fw-bold': fwBold,
            '--aicc-font': '"' + fontZh + '","' + fontEn + '",sans-serif',
            '--aicc-font-en': '"' + fontEn + '","' + fontZh + '",sans-serif',
            '--aicc-font-num': '"' + fontNum + '",sans-serif',
            '--aicc-font-mono': '"' + fontMono + '",monospace',
            '--aicc-cert-thumb-w': certThumb + 'px'
        };

        [preview, scope].forEach(function (node) {
            Object.keys(map).forEach(function (k) {
                node.style.setProperty(k, map[k]);
            });
        });

        // Preview nav is capped so content stays readable, but still tracks width setting.
        var previewNav = Math.round(Math.min(160, Math.max(96, parseInt(width, 10) * 0.52)));
        preview.style.setProperty('--aicc-nav-w-preview', previewNav + 'px');

        if (collapsed) {
            preview.classList.add('is-collapsed');
        } else {
            preview.classList.remove('is-collapsed');
        }

        var galleries = preview.querySelectorAll('[data-pv-cert-gallery]');
        for (var gi = 0; gi < galleries.length; gi++) {
            galleries[gi].style.display = certsOn ? '' : 'none';
        }

        var mark = $('pv-mark');
        var sub = $('pv-sub');
        var eye = $('pv-eyebrow');
        if (mark) {
            mark.textContent = val('ap_brand_mark', 'AICC');
        }
        if (sub) {
            sub.textContent = val('ap_brand_sub', '');
        }
        if (eye) {
            eye.textContent = val('ap_brand_eyebrow', '');
        }
    }

    function renderNavForActiveRole() {
        var preview = $('aicc-appearance-preview');
        var list = $('pv-nav-list');
        if (!preview || !list) {
            return;
        }
        var panel = preview.querySelector('[data-role-panel].is-active');
        if (!panel) {
            return;
        }
        var nav = [];
        try {
            nav = JSON.parse(panel.getAttribute('data-nav') || '[]');
        } catch (e) {
            nav = [];
        }
        list.innerHTML = '';
        for (var i = 0; i < nav.length; i++) {
            var li = document.createElement('li');
            var span = document.createElement('span');
            span.textContent = nav[i];
            if (i === 0) {
                span.className = 'is-active';
            }
            li.appendChild(span);
            list.appendChild(li);
        }
        var title = $('pv-title');
        if (title && panel.getAttribute('data-title')) {
            title.textContent = panel.getAttribute('data-title');
        }
    }

    function setPreviewRole(role) {
        var preview = $('aicc-appearance-preview');
        if (!preview) {
            return;
        }
        var panels = preview.querySelectorAll('[data-role-panel]');
        for (var i = 0; i < panels.length; i++) {
            if (panels[i].getAttribute('data-role-panel') === role) {
                panels[i].classList.add('is-active');
            } else {
                panels[i].classList.remove('is-active');
            }
        }
        var btns = document.querySelectorAll('[data-preview-role]');
        for (var j = 0; j < btns.length; j++) {
            if (btns[j].getAttribute('data-preview-role') === role) {
                btns[j].classList.add('is-active');
            } else {
                btns[j].classList.remove('is-active');
            }
        }
        renderNavForActiveRole();
    }

    function initTabs() {
        var tabs = document.querySelectorAll('.aicc-appearance-tab');
        var panels = document.querySelectorAll('.aicc-appearance-tabpanel');
        for (var i = 0; i < tabs.length; i++) {
            tabs[i].addEventListener('click', function (ev) {
                var key = ev.currentTarget.getAttribute('data-tab');
                for (var t = 0; t < tabs.length; t++) {
                    var on = tabs[t].getAttribute('data-tab') === key;
                    tabs[t].classList.toggle('is-active', on);
                    tabs[t].setAttribute('aria-selected', on ? 'true' : 'false');
                }
                for (var p = 0; p < panels.length; p++) {
                    panels[p].classList.toggle('is-active', panels[p].getAttribute('data-tabpanel') === key);
                }
            });
        }
    }

    function initSliders(catalog) {
        var ranges = document.querySelectorAll('input[type="range"][data-sync-for]');
        for (var i = 0; i < ranges.length; i++) {
            (function (range) {
                var num = $(range.getAttribute('data-sync-for'));
                range.addEventListener('input', function () {
                    if (!num) {
                        return;
                    }
                    var allowed = (num.getAttribute('data-allowed-weights') || '').split(',').filter(Boolean).map(Number);
                    var v = parseInt(range.value, 10);
                    if (allowed.length) {
                        v = nearestWeight(v, allowed);
                        range.value = v;
                    }
                    num.value = v;
                    num.dispatchEvent(new Event('input', {bubbles: true}));
                });
                if (num) {
                    num.addEventListener('input', function () {
                        var allowed = (num.getAttribute('data-allowed-weights') || '').split(',').filter(Boolean).map(Number);
                        var v = parseInt(num.value, 10);
                        if (isNaN(v)) {
                            return;
                        }
                        if (allowed.length) {
                            v = nearestWeight(v, allowed);
                            num.value = v;
                        }
                        range.value = v;
                    });
                    num.addEventListener('change', function () {
                        var allowed = (num.getAttribute('data-allowed-weights') || '').split(',').filter(Boolean).map(Number);
                        var v = parseInt(num.value, 10);
                        var min = parseInt(num.min, 10);
                        var max = parseInt(num.max, 10);
                        if (isNaN(v)) {
                            v = min;
                        }
                        if (v < min) {
                            v = min;
                        }
                        if (v > max) {
                            v = max;
                        }
                        if (allowed.length) {
                            v = nearestWeight(v, allowed);
                        }
                        num.value = v;
                        range.value = v;
                    });
                }
            })(ranges[i]);
        }

        function refreshWeights() {
            applyWeightLimits(catalog, 'ap_font_zh', 'ap_font_weight_body', 'ap_font_weight_body_range');
            applyWeightLimits(catalog, 'ap_font_en', 'ap_font_weight_bold', 'ap_font_weight_bold_range');
        }
        refreshWeights();
        var zh = $('ap_font_zh');
        var en = $('ap_font_en');
        if (zh) {
            zh.addEventListener('change', refreshWeights);
        }
        if (en) {
            en.addEventListener('change', refreshWeights);
        }
    }

    ready(function () {
        var root = $('aicc-appearance-admin');
        var form = $('aicc-appearance-form');
        if (!root || !form) {
            return;
        }
        var catalog = parseJsonAttr(root, 'data-font-catalog', {families: {}, roles: {}});
        var saved = parseJsonAttr(root, 'data-saved', {});

        initTabs();
        initSliders(catalog);

        var roleSwitch = $('aicc-appearance-role-switch');
        if (roleSwitch) {
            roleSwitch.addEventListener('click', function (ev) {
                var btn = ev.target;
                while (btn && btn !== roleSwitch && (!btn.getAttribute || !btn.getAttribute('data-preview-role'))) {
                    btn = btn.parentNode;
                }
                if (!btn || btn === roleSwitch) {
                    return;
                }
                setPreviewRole(btn.getAttribute('data-preview-role'));
            });
        }
        setPreviewRole('manage');

        function refresh() {
            applyPreview(catalog);
            setDirty(isDirty(form, saved));
        }

        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        refresh();

        var resetBtn = $('aicc-appearance-reset');
        if (resetBtn) {
            resetBtn.addEventListener('click', function (ev) {
                var msg = root.getAttribute('data-reset-confirm') || '';
                if (msg && !window.confirm(msg)) {
                    ev.preventDefault();
                }
            });
        }

        // Warn if leaving with unsaved preview changes (does not block Apply).
        window.addEventListener('beforeunload', function (ev) {
            if (!isDirty(form, saved)) {
                return;
            }
            ev.preventDefault();
            ev.returnValue = '';
        });
        form.addEventListener('submit', function () {
            setDirty(false);
            saved = collectFormState(form);
        });
    });
})();
