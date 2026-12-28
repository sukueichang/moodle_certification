(function() {
    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function clamp(value, min, max) {
        return Math.min(max, Math.max(min, value));
    }

    function round1(value) {
        return Math.round(value * 10) / 10;
    }

    ready(function() {
        var stage = document.getElementById('aicc-icert-stage');
        var form = document.getElementById('aicc-icert-form');
        var dock = document.getElementById('aicc-icert-dock');
        if (!stage || !form) {
            return;
        }

        var pageWidth = parseFloat(stage.getAttribute('data-page-width') || '297');
        var pageHeight = parseFloat(stage.getAttribute('data-page-height') || '210');
        var cellPad = parseFloat(stage.getAttribute('data-cell-pad') || '1');
        var cellMinHeight = parseFloat(stage.getAttribute('data-cell-min-height') || '8');
        var cellHeightRatio = parseFloat(stage.getAttribute('data-cell-height-ratio') || '1.25');
        var fontMetrics = {};
        try {
            fontMetrics = JSON.parse(stage.getAttribute('data-font-metrics') || '{}');
        } catch (e) {
            fontMetrics = {};
        }
        var fields = Array.prototype.slice.call(stage.querySelectorAll('.aicc-icert-field'));
        var drag = null;
        var selectedKey = '';

        function fieldNode(key) {
            return document.getElementById('aicc-icert-field-' + key);
        }

        function input(key, name) {
            return document.getElementById('id_' + name + '_' + key);
        }

        function cssFamily(font) {
            if (font === 'msjh' || font === 'msjhb') {
                return 'Microsoft JhengHei, 微軟正黑, sans-serif';
            }
            if (font === 'notosanstc' || font === 'notosanstcb') {
                return 'Noto Sans TC, sans-serif';
            }
            return font + ', sans-serif';
        }

        function isBold(font) {
            return font === 'msjhb' || font === 'notosanstcb' || /b$/.test(font);
        }

        function metricsFor(font) {
            return fontMetrics[font] || {ascent: 760, descent: 240};
        }

        function stageBox() {
            return {
                width: stage.clientWidth,
                height: stage.clientHeight
            };
        }

        function mmToPx(mm, axis) {
            var box = stageBox();
            if (axis === 'y') {
                return (mm / pageHeight) * box.height;
            }
            return (mm / pageWidth) * box.width;
        }

        function pxToMm(px, axis) {
            var box = stageBox();
            if (axis === 'y') {
                return box.height > 0 ? (px / box.height) * pageHeight : 0;
            }
            return box.width > 0 ? (px / box.width) * pageWidth : 0;
        }

        function fontBoxMm(node) {
            var sizePt = parseFloat(node.getAttribute('data-size') || '12');
            var ascent = parseFloat(node.getAttribute('data-ascent') || '760');
            var descent = parseFloat(node.getAttribute('data-descent') || '240');
            var ptToMm = 25.4 / 72;
            return {
                sizePt: sizePt,
                fontMm: sizePt * ptToMm,
                boxMm: ((ascent + descent) / 1000) * sizePt * ptToMm
            };
        }

        function textTopMm(node) {
            var y = parseFloat(node.getAttribute('data-y') || '0');
            var box = fontBoxMm(node);
            var cellH = Math.max(cellMinHeight, box.fontMm * cellHeightRatio);
            return y + ((cellH - box.boxMm) / 2);
        }

        function textAnchorMm(node) {
            var x = parseFloat(node.getAttribute('data-x') || '0');
            var align = node.getAttribute('data-align') || 'L';
            if (align === 'R') {
                return x - cellPad;
            }
            if (align === 'C') {
                return x;
            }
            return x + cellPad;
        }

        function scaleFont(node) {
            var box = stageBox();
            var sizePt = parseFloat(node.getAttribute('data-size') || '12');
            if (!(sizePt > 0) || !(box.width > 0) || !(pageWidth > 0)) {
                return;
            }
            var px = sizePt * (25.4 / 72) * (box.width / pageWidth);
            var ascent = parseFloat(node.getAttribute('data-ascent') || '760');
            var descent = parseFloat(node.getAttribute('data-descent') || '240');
            node.style.fontSize = px + 'px';
            node.style.lineHeight = String((ascent + descent) / 1000);
            node.style.height = mmToPx(fontBoxMm(node).boxMm, 'y') + 'px';
        }

        function place(node) {
            var align = node.getAttribute('data-align') || 'L';
            scaleFont(node);
            node.style.left = mmToPx(textAnchorMm(node), 'x') + 'px';
            node.style.top = mmToPx(textTopMm(node), 'y') + 'px';
            if (align === 'C') {
                node.style.transform = 'translateX(-50%)';
            } else if (align === 'R') {
                node.style.transform = 'translateX(-100%)';
            } else {
                node.style.transform = 'none';
            }
            node.classList.toggle('is-hidden', node.getAttribute('data-visible') !== '1');
        }

        function placeAll() {
            fields.forEach(place);
        }

        function selectField(key) {
            selectedKey = key || '';
            fields.forEach(function(node) {
                node.classList.toggle('is-selected', node.getAttribute('data-key') === key);
            });
            Array.prototype.forEach.call(form.querySelectorAll('.aicc-icert-card'), function(card) {
                card.classList.toggle('is-selected', card.getAttribute('data-key') === key);
            });
            Array.prototype.forEach.call(form.querySelectorAll('.aicc-icert-chip'), function(chip) {
                chip.classList.toggle('is-selected', chip.getAttribute('data-key') === key);
            });
            if (dock) {
                if (key) {
                    dock.hidden = false;
                    placeDock();
                    revealSelected();
                } else {
                    dock.hidden = true;
                }
            }
        }

        function placeDock() {
            if (!dock || dock.hidden) {
                return;
            }
            var work = stage.closest('.aicc-shell__work') || stage.parentElement;
            var box = work.getBoundingClientRect();
            var width = Math.min(720, Math.max(260, box.width - 24));
            var left = box.left + Math.max(12, (box.width - width) / 2);
            dock.style.left = left + 'px';
            dock.style.width = width + 'px';
            dock.style.right = 'auto';
            dock.style.transform = 'none';
        }

        function scrollParent() {
            return stage.closest('.aicc-shell__work') || document.scrollingElement || document.documentElement;
        }

        function revealSelected() {
            var node = fieldNode(selectedKey);
            if (!node || !dock || dock.hidden || node.getAttribute('data-visible') !== '1') {
                return;
            }
            var scroller = scrollParent();
            var fieldBox = node.getBoundingClientRect();
            var dockBox = dock.getBoundingClientRect();
            var gap = 16;
            if (fieldBox.bottom > dockBox.top - gap) {
                scroller.scrollTop += fieldBox.bottom - dockBox.top + gap;
            } else if (fieldBox.top < gap) {
                scroller.scrollTop += fieldBox.top - gap;
            }
        }

        function typingTarget(target) {
            if (!target || !target.tagName) {
                return false;
            }
            var tag = target.tagName.toLowerCase();
            return tag === 'input' || tag === 'select' || tag === 'textarea' || target.isContentEditable;
        }

        function nudgeSelected(dx, dy) {
            if (!selectedKey) {
                return;
            }
            var node = fieldNode(selectedKey);
            if (!node || node.getAttribute('data-visible') !== '1') {
                return;
            }
            var x = parseFloat(node.getAttribute('data-x') || '0') + dx;
            var y = parseFloat(node.getAttribute('data-y') || '0') + dy;
            writePosition(selectedKey, clamp(x, 0, pageWidth), clamp(y, 0, pageHeight));
        }

        function syncFromInputs(key) {
            var node = fieldNode(key);
            if (!node) {
                return;
            }
            var x = input(key, 'x');
            var y = input(key, 'y');
            var font = input(key, 'font');
            var size = input(key, 'size');
            var color = input(key, 'color');
            var align = input(key, 'align');
            var visible = input(key, 'visible');
            node.setAttribute('data-x', x ? x.value : '0');
            node.setAttribute('data-y', y ? y.value : '0');
            node.setAttribute('data-align', align ? align.value : 'L');
            node.setAttribute('data-visible', visible && visible.checked ? '1' : '0');
            if (font) {
                var metric = metricsFor(font.value);
                node.setAttribute('data-font', font.value);
                node.setAttribute('data-ascent', metric.ascent);
                node.setAttribute('data-descent', metric.descent);
                node.style.fontFamily = cssFamily(font.value);
                node.style.fontWeight = isBold(font.value) ? '700' : '400';
            }
            if (size) {
                node.setAttribute('data-size', size.value);
            }
            if (color) {
                node.style.color = color.value;
            }
            place(node);
        }

        function writePosition(key, x, y) {
            var xin = input(key, 'x');
            var yin = input(key, 'y');
            if (xin) {
                xin.value = String(round1(x));
            }
            if (yin) {
                yin.value = String(round1(y));
            }
            syncFromInputs(key);
        }

        function storedFromPointer(node, clientX, clientY) {
            var rect = stage.getBoundingClientRect();
            var style = window.getComputedStyle(stage);
            var borderL = parseFloat(style.borderLeftWidth) || 0;
            var borderT = parseFloat(style.borderTopWidth) || 0;
            var visualX = pxToMm(clientX - rect.left - borderL, 'x');
            var visualY = pxToMm(clientY - rect.top - borderT, 'y');
            var align = node.getAttribute('data-align') || 'L';
            var box = fontBoxMm(node);
            var cellH = Math.max(cellMinHeight, box.fontMm * cellHeightRatio);
            var y = visualY - ((cellH - box.boxMm) / 2);
            var x = visualX;
            if (align === 'L') {
                x = visualX - cellPad;
            } else if (align === 'R') {
                x = visualX + cellPad;
            }
            return {x: x, y: y};
        }

        fields.forEach(function(node) {
            node.addEventListener('pointerdown', function(event) {
                if (node.getAttribute('data-visible') !== '1') {
                    return;
                }
                event.preventDefault();
                var key = node.getAttribute('data-key');
                selectField(key);
                node.setPointerCapture(event.pointerId);
                drag = {
                    key: key,
                    pointerId: event.pointerId
                };
            });
            node.addEventListener('click', function() {
                selectField(node.getAttribute('data-key'));
            });
        });

        stage.addEventListener('pointermove', function(event) {
            if (!drag || event.pointerId !== drag.pointerId) {
                return;
            }
            var node = fieldNode(drag.key);
            if (!node) {
                return;
            }
            var stored = storedFromPointer(node, event.clientX, event.clientY);
            writePosition(drag.key, clamp(stored.x, 0, pageWidth), clamp(stored.y, 0, pageHeight));
        });

        function endDrag(event) {
            if (!drag || (event && event.pointerId !== drag.pointerId)) {
                return;
            }
            drag = null;
        }
        stage.addEventListener('pointerup', endDrag);
        stage.addEventListener('pointercancel', endDrag);

        form.addEventListener('input', function(event) {
            var target = event.target;
            if (!target || !target.id) {
                return;
            }
            var match = target.id.match(/^id_(x|y|font|size|color|align|visible)_(.+)$/);
            if (!match) {
                return;
            }
            syncFromInputs(match[2]);
        });
        form.addEventListener('change', function(event) {
            var target = event.target;
            if (!target || !target.id) {
                return;
            }
            var match = target.id.match(/^id_(x|y|font|size|color|align|visible)_(.+)$/);
            if (!match) {
                return;
            }
            syncFromInputs(match[2]);
        });

        Array.prototype.forEach.call(form.querySelectorAll('.aicc-icert-chip'), function(chip) {
            chip.addEventListener('click', function() {
                selectField(chip.getAttribute('data-key'));
            });
        });

        document.addEventListener('keydown', function(event) {
            if (!selectedKey || typingTarget(event.target)) {
                return;
            }
            var step = event.shiftKey ? 2 : 0.5;
            var dx = 0;
            var dy = 0;
            if (event.key === 'ArrowLeft') {
                dx = -step;
            } else if (event.key === 'ArrowRight') {
                dx = step;
            } else if (event.key === 'ArrowUp') {
                dy = -step;
            } else if (event.key === 'ArrowDown') {
                dy = step;
            } else {
                return;
            }
            event.preventDefault();
            nudgeSelected(dx, dy);
        });

        var work = stage.closest('.aicc-shell__work');
        if (work) {
            work.style.overflowX = 'auto';
        }

        window.addEventListener('resize', function() {
            placeAll();
            placeDock();
        });
        var workScroller = stage.closest('.aicc-shell__work');
        if (workScroller) {
            workScroller.addEventListener('scroll', placeDock);
        }
        if (window.ResizeObserver && workScroller) {
            new ResizeObserver(function() {
                placeDock();
            }).observe(workScroller);
        }
        var drawer = document.getElementById('nav-drawer');
        if (drawer) {
            drawer.addEventListener('transitionend', placeDock);
        }
        document.addEventListener('click', function(event) {
            var target = event.target;
            if (!target || !target.closest) {
                return;
            }
            if (target.closest('[data-action="toggle-drawer"], .aicc-shell__toggle, .aicc-nav-toggle, button')) {
                window.setTimeout(placeDock, 0);
                window.setTimeout(placeDock, 320);
            }
        });
        placeAll();
        placeDock();
        if (fields[0]) {
            selectField(fields[0].getAttribute('data-key'));
        }
    });
})();
