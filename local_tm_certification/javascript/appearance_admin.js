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
        if (out.login_motion_enabled === undefined) {
            out.login_motion_enabled = '0';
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
            'dash_certs_enabled', 'dash_certs_thumb_width',
            'login_footer_text', 'login_privacy_url', 'login_contact_url',
            'login_logo_height', 'login_logo_tm_height', 'login_bg_size', 'login_bg_position', 'login_bg_overlay',
            'login_bg_color', 'login_bg_gradient_to',
            'login_brand_mark', 'login_brand_sub', 'login_brand_eyebrow', 'login_heading',
            'login_card_align', 'login_card_width', 'login_card_radius',
            'login_card_shadow', 'login_card_bg', 'login_motion_enabled'
        ];
        var boolKeys = {
            sidebar_collapsed_default: 1,
            motion_enabled: 1,
            dash_certs_enabled: 1,
            login_motion_enabled: 1
        };
        for (var i = 0; i < watch.length; i++) {
            var k = watch[i];
            var a = cur.hasOwnProperty(k) ? String(cur[k]) : '0';
            if (!boolKeys[k] && !cur.hasOwnProperty(k)) {
                a = '';
            }
            var b = base.hasOwnProperty(k) ? String(base[k]) : '';
            if (k.indexOf('color_') === 0 || k === 'login_bg_color' || k === 'login_bg_gradient_to' || k === 'login_card_bg') {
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
        var motionMs = val('ap_motion_ms', '280');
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
            galleries[gi].style.setProperty('--aicc-cert-thumb-w', certThumb + 'px');
            if (certsOn) {
                galleries[gi].style.removeProperty('display');
                galleries[gi].removeAttribute('hidden');
                galleries[gi].classList.remove('is-hidden');
            } else {
                galleries[gi].style.display = 'none';
            }
            var cards = galleries[gi].querySelectorAll('.aicc-cert-gallery__card');
            for (var ci = 0; ci < cards.length; ci++) {
                cards[ci].style.maxWidth = certThumb + 'px';
                cards[ci].style.width = '100%';
            }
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

        applyLoginPreview();

        // Auto-replay when motion settings change so Admin sees duration live.
        var motionKey = (motionOn ? '1' : '0') + ':' + motionMs;
        if (typeof applyPreview._lastMotionKey !== 'undefined' && applyPreview._lastMotionKey !== motionKey) {
            replayMotionPreview();
        }
        applyPreview._lastMotionKey = motionKey;
    }

    function replayMotionPreview() {
        var preview = $('aicc-appearance-preview');
        var mode = $('aicc-appearance-preview-mode');
        if (!preview || !mode) {
            return;
        }
        // Same class as live Dashboard shell (.aicc-motion-play + aicc-enter-rise).
        if (!mode.classList.contains('is-dash')) {
            setPreviewMode('dash');
        }
        preview.classList.remove('aicc-motion-play');
        void preview.offsetWidth;
        preview.classList.add('aicc-motion-play');
        var ms = parseInt(val('ap_motion_ms', '280'), 10);
        if (isNaN(ms) || ms < 0) {
            ms = 280;
        }
        if (val('ap_motion_enabled', '1') !== '1') {
            ms = 0;
        }
        // Keep aicc-motion-play on (matches live pages); no separate replay-only class.
        window.clearTimeout(replayMotionPreview._timer);
        replayMotionPreview._timer = window.setTimeout(function () {
            /* no-op: class stays so hover transitions remain under --aicc-motion */
        }, Math.max(80, ms + Math.round(ms * 0.4) + 40));
    }

    function shadowCss(name) {
        if (name === 'none') {
            return 'none';
        }
        if (name === 'soft') {
            return '0 6px 18px rgba(8,24,32,.12)';
        }
        return '0 12px 32px rgba(8,24,32,.2)';
    }

    function applyLoginPreview() {
        var root = $('aicc-login-preview-root');
        if (!root) {
            return;
        }
        var brandMark = val('ap_login_brand_mark', '') || val('ap_brand_mark', 'AICC');
        var brandSub = val('ap_login_brand_sub', '') || val('ap_brand_sub', '');
        var brandEye = val('ap_login_brand_eyebrow', '') || val('ap_brand_eyebrow', '');
        var heading = val('ap_login_heading', '');
        var overlay = (parseInt(val('ap_login_bg_overlay', '45'), 10) || 0) / 100;
        var from = val('ap_login_bg_color', '#0b1c24');
        var to = val('ap_login_bg_gradient_to', '#0a7a9c');
        var map = {
            '--aicc-login-logo-h': val('ap_login_logo_height', '72') + 'px',
            '--aicc-login-logo-tm-h': val('ap_login_logo_tm_height', '72') + 'px',
            '--aicc-login-bg-size': val('ap_login_bg_size', 'cover'),
            '--aicc-login-bg-pos': val('ap_login_bg_position', 'center'),
            '--aicc-login-overlay': String(overlay),
            '--aicc-login-bg-color': from,
            '--aicc-login-bg-gradient': 'linear-gradient(145deg,' + from + ' 0%,' + to + ' 100%)',
            '--aicc-login-card-w': val('ap_login_card_width', '400') + 'px',
            '--aicc-login-card-radius': val('ap_login_card_radius', '12') + 'px',
            '--aicc-login-card-shadow': shadowCss(val('ap_login_card_shadow', 'medium')),
            '--aicc-login-card-bg': val('ap_login_card_bg', '#ffffff'),
            '--aicc-blue': val('ap_color_primary', '#005f7e'),
            '--aicc-blue-mid': val('ap_color_primary_mid', '#0a7a9c'),
            '--aicc-green': val('ap_color_accent', '#74b42a'),
            '--aicc-ink': val('ap_color_ink', '#102028'),
            '--aicc-muted': val('ap_color_muted', '#4f646e'),
            '--aicc-font-size': val('ap_font_size_base', '16') + 'px',
            '--aicc-fw-body': val('ap_font_weight_body', '400'),
            '--aicc-fw-bold': val('ap_font_weight_bold', '700'),
            '--aicc-motion': val('ap_login_motion_enabled', '1') === '1'
                ? (val('ap_motion_ms', '280') + 'ms') : '0ms'
        };
        Object.keys(map).forEach(function (k) {
            root.style.setProperty(k, map[k]);
        });

        var draftBg = val('ap_login_bg_dataurl', '');
        if (draftBg) {
            root.style.setProperty('--aicc-login-bg-image', 'url("' + draftBg + '")');
        }

        root.classList.toggle('aicc-login--motion', val('ap_login_motion_enabled', '1') === '1');
        root.classList.remove('aicc-login--align-center', 'aicc-login--align-left', 'aicc-login--align-right');
        root.classList.add('aicc-login--align-' + (val('ap_login_card_align', 'center') || 'center'));

        var markEl = root.querySelector('.aicc-login__mark');
        var subEl = root.querySelector('.aicc-login__sub');
        var eyeEl = root.querySelector('.aicc-login__eyebrow');
        var titleEl = root.querySelector('.aicc-login__title');
        var footerEl = root.querySelector('.aicc-login__footer-text');
        if (markEl) {
            markEl.textContent = brandMark;
        }
        if (subEl) {
            subEl.textContent = brandSub;
        }
        if (eyeEl) {
            eyeEl.textContent = brandEye;
        }
        if (titleEl && heading) {
            titleEl.textContent = heading;
        }
        if (footerEl) {
            var ft = val('ap_login_footer_text', '');
            if (ft) {
                footerEl.textContent = ft;
            }
        }

        syncDualLoginLogos(root);
    }

    function syncDualLoginLogos(root) {
        var brand = root.querySelector('.aicc-login__brand');
        if (!brand) {
            return;
        }

        function fieldLabel(id, fallback) {
            var node = document.querySelector('label[for="' + id + '"]');
            if (!node) {
                return fallback;
            }
            var text = String(node.textContent || '').replace(/^\s+|\s+$/g, '');
            return text || fallback;
        }

        function slotState(slot) {
            var isTm = slot === 'tm';
            var clearEl = $(isTm ? 'ap_login_logo_tm_clear' : 'ap_login_logo_clear');
            return {
                slot: slot,
                draft: val(isTm ? 'ap_login_logo_tm_dataurl' : 'ap_login_logo_dataurl', ''),
                clear: !!(clearEl && clearEl.checked),
                alt: fieldLabel(
                    isTm ? 'ap_login_logo_tm_file' : 'ap_login_logo_file',
                    isTm ? 'TM Logo' : 'TC Logo'
                )
            };
        }

        var row = brand.querySelector('.aicc-login__logos');

        function ensureRow() {
            if (!row) {
                row = document.createElement('div');
                row.className = 'aicc-login__logos';
                brand.insertBefore(row, brand.firstChild);
            }
            return row;
        }

        function findImg(slot) {
            if (row) {
                var scoped = row.querySelector('.aicc-login__logo--' + slot);
                if (scoped) {
                    return scoped;
                }
            }
            return brand.querySelector('.aicc-login__logo--' + slot);
        }

        function shown(img) {
            return !!(img && img.style.display !== 'none' && img.getAttribute('src'));
        }

        function applySlot(state) {
            var img = findImg(state.slot);
            if (state.clear) {
                if (img) {
                    img.style.display = 'none';
                }
                return;
            }
            var src = state.draft || (img ? (img.getAttribute('src') || '') : '');
            if (!src) {
                if (img) {
                    img.style.display = 'none';
                }
                return;
            }
            ensureRow();
            if (!img) {
                img = document.createElement('img');
                img.alt = state.alt;
            }
            img.className = 'aicc-login__logo aicc-login__logo--' + state.slot;
            if (!img.alt) {
                img.alt = state.alt;
            }
            if (state.draft && img.getAttribute('src') !== state.draft) {
                img.src = state.draft;
            }
            img.style.display = '';
            if (state.slot === 'tc') {
                var anchor = row.querySelector('.aicc-login__logo-sep') || row.querySelector('.aicc-login__logo--tm');
                if (anchor) {
                    if (img.nextSibling !== anchor) {
                        row.insertBefore(img, anchor);
                    }
                } else if (row.firstChild !== img) {
                    row.insertBefore(img, row.firstChild);
                }
            } else if (row.lastChild !== img) {
                row.appendChild(img);
            }
        }

        applySlot(slotState('tc'));
        applySlot(slotState('tm'));

        row = brand.querySelector('.aicc-login__logos');
        if (!row) {
            return;
        }
        var tcImg = row.querySelector('.aicc-login__logo--tc');
        var tmImg = row.querySelector('.aicc-login__logo--tm');
        var both = shown(tcImg) && shown(tmImg);
        var sepEl = row.querySelector('.aicc-login__logo-sep');
        if (both) {
            if (!sepEl) {
                sepEl = document.createElement('span');
                sepEl.className = 'aicc-login__logo-sep';
                sepEl.setAttribute('aria-hidden', 'true');
            }
            sepEl.style.display = '';
            if (sepEl.nextSibling !== tmImg) {
                row.insertBefore(sepEl, tmImg);
            }
        } else if (sepEl) {
            sepEl.style.display = 'none';
        }
        row.style.display = (shown(tcImg) || shown(tmImg)) ? '' : 'none';
    }

    function setPreviewMode(mode) {
        var host = $('aicc-appearance-preview-mode');
        if (!host) {
            return;
        }
        var isLogin = mode === 'login';
        host.classList.toggle('is-login', isLogin);
        host.classList.toggle('is-dash', !isLogin);

        // Clear any leftover inline display so CSS class rules control visibility.
        ['aicc-appearance-login-preview-wrap', 'aicc-appearance-device-switch',
            'aicc-appearance-preview-hint-login', 'aicc-appearance-preview-hint-dash',
            'aicc-appearance-preview', 'aicc-appearance-role-switch'].forEach(function (id) {
            var el = $(id);
            if (el) {
                el.style.removeProperty('display');
            }
        });

        if (isLogin) {
            applyLoginPreview();
        }
    }

    function setPreviewDevice(device) {
        var frame = $('aicc-appearance-login-frame');
        if (frame) {
            frame.setAttribute('data-device', device);
        }
        var btns = document.querySelectorAll('[data-preview-device]');
        for (var i = 0; i < btns.length; i++) {
            btns[i].classList.toggle('is-active', btns[i].getAttribute('data-preview-device') === device);
        }
    }

    function readFileAsDataUrl(file, maxBytes, hiddenId, onDone) {
        if (!file) {
            return;
        }
        if (file.size > maxBytes) {
            window.alert('File too large');
            return;
        }
        if (!/^image\/(png|jpeg|gif|webp)$/i.test(file.type)) {
            window.alert('Unsupported image type');
            return;
        }
        var reader = new FileReader();
        reader.onload = function () {
            var hidden = $(hiddenId);
            if (hidden) {
                hidden.value = String(reader.result || '');
            }
            if (onDone) {
                onDone();
            }
        };
        reader.readAsDataURL(file);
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
        var tablist = tabs.length ? tabs[0].parentNode : null;
        var indicator = null;
        var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (tablist && !reduced) {
            indicator = document.createElement('span');
            indicator.className = 'aicc-appearance-tab-indicator';
            indicator.setAttribute('aria-hidden', 'true');
            tablist.appendChild(indicator);
        }

        function syncIndicator() {
            if (!indicator || !tablist) {
                return;
            }
            var active = tablist.querySelector('.aicc-appearance-tab.is-active');
            if (!active) {
                indicator.classList.remove('is-ready');
                return;
            }
            indicator.style.width = active.offsetWidth + 'px';
            indicator.style.transform = 'translate3d(' + active.offsetLeft + 'px, ' + (active.offsetTop + active.offsetHeight - 3) + 'px, 0)';
            indicator.classList.add('is-ready');
        }

        syncIndicator();
        if (indicator) {
            window.addEventListener('resize', syncIndicator);
        }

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
                syncIndicator();
                setPreviewMode(key === 'login' ? 'login' : 'dash');
                if (key === 'login') {
                    applyLoginPreview();
                }
                if (key === 'certs') {
                    setPreviewRole('examinee');
                }
                if (key === 'motion') {
                    replayMotionPreview();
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
        setPreviewDevice('desktop');

        var deviceSwitch = $('aicc-appearance-device-switch');
        if (deviceSwitch) {
            deviceSwitch.addEventListener('click', function (ev) {
                var btn = ev.target;
                while (btn && btn !== deviceSwitch && (!btn.getAttribute || !btn.getAttribute('data-preview-device'))) {
                    btn = btn.parentNode;
                }
                if (!btn || btn === deviceSwitch) {
                    return;
                }
                setPreviewDevice(btn.getAttribute('data-preview-device'));
            });
        }

        var logoFile = $('ap_login_logo_file');
        if (logoFile) {
            logoFile.addEventListener('change', function () {
                readFileAsDataUrl(logoFile.files && logoFile.files[0], 512000, 'ap_login_logo_dataurl', refresh);
            });
        }
        var logoTmFile = $('ap_login_logo_tm_file');
        if (logoTmFile) {
            logoTmFile.addEventListener('change', function () {
                readFileAsDataUrl(logoTmFile.files && logoTmFile.files[0], 512000, 'ap_login_logo_tm_dataurl', refresh);
            });
        }
        var bgFile = $('ap_login_bg_file');
        if (bgFile) {
            bgFile.addEventListener('change', function () {
                readFileAsDataUrl(bgFile.files && bgFile.files[0], 1572864, 'ap_login_bg_dataurl', refresh);
            });
        }

        function refresh() {
            applyPreview(catalog);
            setDirty(isDirty(form, saved));
        }

        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        refresh();

        var replayBtn = $('aicc-appearance-replay-motion');
        if (replayBtn) {
            replayBtn.addEventListener('click', function (ev) {
                ev.preventDefault();
                replayMotionPreview();
            });
        }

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
