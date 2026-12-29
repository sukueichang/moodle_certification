(function() {
    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    ready(function() {
        var root = document.getElementById('aicc-cgallery');
        if (!root) {
            return;
        }

        var viewport = document.getElementById('aicc-cgallery-viewport');
        var loading = document.getElementById('aicc-cgallery-loading');
        var errorBox = document.getElementById('aicc-cgallery-error');
        var download = document.getElementById('aicc-cgallery-download');
        var levelLabel = document.getElementById('aicc-cgallery-level');
        var current = root.getAttribute('data-default') || '';

        function pageRoot() {
            return root.parentNode || document;
        }

        function stages() {
            return Array.prototype.slice.call(pageRoot().querySelectorAll('.aicc-cgallery-stage'));
        }

        function metricsOf(stage) {
            try {
                return JSON.parse(stage.getAttribute('data-font-metrics') || '{}');
            } catch (e) {
                return {};
            }
        }

        function placeStage(stage) {
            var pageWidth = parseFloat(stage.getAttribute('data-page-width') || '297');
            var pageHeight = parseFloat(stage.getAttribute('data-page-height') || '210');
            var cellPad = parseFloat(stage.getAttribute('data-cell-pad') || '1');
            var cellMinHeight = parseFloat(stage.getAttribute('data-cell-min-height') || '8');
            var cellHeightRatio = parseFloat(stage.getAttribute('data-cell-height-ratio') || '1.25');
            var fontMetrics = metricsOf(stage);
            var box = {width: stage.clientWidth, height: stage.clientHeight};

            function mmToPx(mm, axis) {
                if (axis === 'y') {
                    return (mm / pageHeight) * box.height;
                }
                return (mm / pageWidth) * box.width;
            }

            Array.prototype.forEach.call(stage.querySelectorAll('.aicc-icert-field'), function(node) {
                var sizePt = parseFloat(node.getAttribute('data-size') || '12');
                var font = node.getAttribute('data-font') || '';
                var metric = fontMetrics[font] || {
                    ascent: parseFloat(node.getAttribute('data-ascent') || '760'),
                    descent: parseFloat(node.getAttribute('data-descent') || '240')
                };
                var ptToMm = 25.4 / 72;
                var fontMm = sizePt * ptToMm;
                var boxMm = ((metric.ascent + metric.descent) / 1000) * sizePt * ptToMm;
                var cellH = Math.max(cellMinHeight, fontMm * cellHeightRatio);
                var y = parseFloat(node.getAttribute('data-y') || '0');
                var x = parseFloat(node.getAttribute('data-x') || '0');
                var align = node.getAttribute('data-align') || 'L';
                var anchor = x + cellPad;
                if (align === 'R') {
                    anchor = x - cellPad;
                } else if (align === 'C') {
                    anchor = x;
                }
                if (sizePt > 0 && box.width > 0 && pageWidth > 0) {
                    node.style.fontSize = (sizePt * ptToMm * (box.width / pageWidth)) + 'px';
                    node.style.lineHeight = String((metric.ascent + metric.descent) / 1000);
                    node.style.height = mmToPx(boxMm, 'y') + 'px';
                }
                node.style.left = mmToPx(anchor, 'x') + 'px';
                node.style.top = mmToPx(y + ((cellH - boxMm) / 2), 'y') + 'px';
                if (align === 'C') {
                    node.style.transform = 'translateX(-50%)';
                } else if (align === 'R') {
                    node.style.transform = 'translateX(-100%)';
                } else {
                    node.style.transform = 'none';
                }
                node.classList.toggle('is-hidden', node.getAttribute('data-visible') !== '1');
            });
        }

        function placeAll() {
            stages().forEach(function(stage) {
                if (stage.clientWidth > 0) {
                    placeStage(stage);
                }
            });
        }

        function setLoading(on) {
            if (loading) {
                loading.hidden = !on;
            }
        }

        function setError(message) {
            if (!errorBox) {
                return;
            }
            if (message) {
                errorBox.hidden = false;
                errorBox.textContent = message;
            } else {
                errorBox.hidden = true;
                errorBox.textContent = '';
            }
        }

        function waitForBackground(stage, done) {
            var url = stage ? stage.getAttribute('data-bg') : '';
            if (!url) {
                done(true);
                return;
            }
            var img = new Image();
            img.onload = function() { done(true); };
            img.onerror = function() { done(false); };
            img.src = url;
        }

        function showLevel(level) {
            var panels = Array.prototype.slice.call(root.querySelectorAll('.aicc-cgallery-panel'));
            var thumbs = Array.prototype.slice.call(pageRoot().querySelectorAll('.aicc-cgallery-thumb'));
            var active = null;
            panels.forEach(function(panel) {
                var on = panel.getAttribute('data-level') === level;
                panel.classList.toggle('is-active', on);
                if (on) {
                    active = panel;
                }
            });
            thumbs.forEach(function(thumb) {
                var on = thumb.getAttribute('data-level') === level;
                thumb.classList.toggle('is-selected', on);
                thumb.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            if (!active) {
                return;
            }
            current = level;
            if (levelLabel) {
                levelLabel.textContent = active.getAttribute('data-label') || '';
            }
            if (download) {
                var href = active.getAttribute('data-download') || '';
                if (href) {
                    download.hidden = false;
                    download.setAttribute('href', href);
                } else {
                    download.hidden = true;
                    download.setAttribute('href', '#');
                }
            }
            setError('');
            if (active.getAttribute('data-ready') !== '1') {
                setLoading(false);
                return;
            }
            var stage = active.querySelector('.aicc-cgallery-stage');
            placeStage(stage);
            setLoading(true);
            waitForBackground(stage, function(ok) {
                if (current !== level) {
                    return;
                }
                setLoading(false);
                if (!ok) {
                    setError(root.getAttribute('data-failed') || '');
                }
                placeStage(stage);
            });
        }

        Array.prototype.forEach.call(pageRoot().querySelectorAll('.aicc-cgallery-thumb'), function(thumb) {
            thumb.addEventListener('click', function() {
                var level = thumb.getAttribute('data-level');
                if (level !== current) {
                    showLevel(level);
                }
            });
        });

        if (window.ResizeObserver && viewport) {
            new ResizeObserver(placeAll).observe(viewport);
        }
        window.addEventListener('resize', placeAll);

        showLevel(current);
        placeAll();
        window.setTimeout(placeAll, 200);
    });
})();
