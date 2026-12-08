/**
 * Live preview for AICC appearance admin (no arbitrary CSS injection).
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

    function val(id, fallback) {
        var el = document.getElementById(id);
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

    function applyPreview() {
        var preview = document.getElementById('aicc-appearance-preview');
        var scope = document.querySelector('.aicc-appearance-admin');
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
            '--aicc-font-mono': '"' + fontMono + '",monospace'
        };

        [preview, scope].forEach(function (node) {
            Object.keys(map).forEach(function (k) {
                node.style.setProperty(k, map[k]);
            });
        });

        var mark = document.getElementById('pv-mark');
        var sub = document.getElementById('pv-sub');
        var eye = document.getElementById('pv-eyebrow');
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

    ready(function () {
        var form = document.getElementById('aicc-appearance-form');
        if (!form) {
            return;
        }
        form.addEventListener('input', applyPreview);
        form.addEventListener('change', applyPreview);
        applyPreview();
    });
})();
