(function() {
    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function formatSize(bytes) {
        if (bytes >= 1048576) {
            return (bytes / 1048576).toFixed(1) + ' MB';
        }
        if (bytes >= 1024) {
            return Math.round(bytes / 1024) + ' KB';
        }
        return bytes + ' B';
    }

    ready(function() {
        Array.prototype.forEach.call(document.querySelectorAll('.aicc-qual-upload'), function(form) {
            var fileInput = form.querySelector('.aicc-qual-file');
            var urlInput = form.querySelector('.aicc-qual-input');
            var drop = form.querySelector('.aicc-qual-drop');
            var picked = form.querySelector('.aicc-qual-filepicked');
            var progress = form.querySelector('.aicc-qual-progress');
            var bar = form.querySelector('.aicc-qual-progress__bar');
            var progressText = form.querySelector('.aicc-qual-progress__text');
            var errorBox = form.querySelector('.aicc-qual-upload__error');
            var maxBytes = parseInt(form.getAttribute('data-max-bytes') || '0', 10);
            var mode = 'file';

            function setError(message) {
                if (errorBox) {
                    errorBox.textContent = message || '';
                }
            }

            function showPicked() {
                if (!picked || !fileInput) {
                    return;
                }
                if (fileInput.files && fileInput.files[0]) {
                    picked.textContent = fileInput.files[0].name + ' · ' + formatSize(fileInput.files[0].size);
                } else {
                    picked.textContent = '';
                }
            }

            function setMode(next) {
                mode = next === 'url' ? 'url' : 'file';
                Array.prototype.forEach.call(form.querySelectorAll('.aicc-qual-switch__btn'), function(btn) {
                    btn.classList.toggle('is-active', btn.getAttribute('data-mode') === mode);
                });
                Array.prototype.forEach.call(form.querySelectorAll('[data-mode-panel]'), function(panel) {
                    panel.hidden = panel.getAttribute('data-mode-panel') !== mode;
                });
                if (fileInput) {
                    fileInput.disabled = mode !== 'file';
                    if (mode !== 'file') {
                        fileInput.value = '';
                    }
                }
                if (urlInput) {
                    urlInput.disabled = mode !== 'url';
                    if (mode !== 'url') {
                        urlInput.value = '';
                    }
                }
                showPicked();
                setError('');
            }

            Array.prototype.forEach.call(form.querySelectorAll('.aicc-qual-switch__btn'), function(btn) {
                btn.addEventListener('click', function() {
                    setMode(btn.getAttribute('data-mode'));
                });
            });

            if (fileInput) {
                fileInput.addEventListener('change', function() {
                    showPicked();
                    setError('');
                });
            }

            if (drop && fileInput) {
                drop.addEventListener('click', function(event) {
                    if (event.target.closest('label')) {
                        return;
                    }
                    fileInput.click();
                });
                ['dragenter', 'dragover'].forEach(function(name) {
                    drop.addEventListener(name, function(event) {
                        event.preventDefault();
                        drop.classList.add('is-drag');
                    });
                });
                ['dragleave', 'drop'].forEach(function(name) {
                    drop.addEventListener(name, function(event) {
                        event.preventDefault();
                        drop.classList.remove('is-drag');
                    });
                });
                drop.addEventListener('drop', function(event) {
                    var files = event.dataTransfer && event.dataTransfer.files;
                    if (!files || !files.length) {
                        return;
                    }
                    setMode('file');
                    try {
                        fileInput.files = files;
                    } catch (e) {
                        return;
                    }
                    showPicked();
                });
            }

            form.addEventListener('submit', function(event) {
                setError('');
                if (mode === 'file') {
                    if (!fileInput || !fileInput.files || !fileInput.files[0]) {
                        event.preventDefault();
                        setError(form.getAttribute('data-need-source') || '');
                        return;
                    }
                    if (maxBytes > 0 && fileInput.files[0].size > maxBytes) {
                        event.preventDefault();
                        setError(form.getAttribute('data-too-large') || '');
                        return;
                    }
                } else if (!urlInput || !urlInput.value.trim()) {
                    event.preventDefault();
                    setError(form.getAttribute('data-need-source') || '');
                    return;
                }

                if (!window.XMLHttpRequest || !window.FormData) {
                    return;
                }
                event.preventDefault();
                var data = new FormData(form);
                var xhr = new XMLHttpRequest();
                xhr.open('POST', form.getAttribute('action') || window.location.href);
                if (progress) {
                    progress.hidden = false;
                }
                xhr.upload.addEventListener('progress', function(uploadEvent) {
                    if (!uploadEvent.lengthComputable || !bar || !progressText) {
                        return;
                    }
                    var pct = Math.round((uploadEvent.loaded / uploadEvent.total) * 100);
                    bar.style.width = pct + '%';
                    progressText.textContent = pct + '%';
                });
                xhr.addEventListener('load', function() {
                    window.location.href = xhr.responseURL || window.location.href;
                });
                xhr.addEventListener('error', function() {
                    if (progress) {
                        progress.hidden = true;
                    }
                    setError(form.getAttribute('data-uploading') || '');
                    form.submit();
                });
                xhr.send(data);
            });

            setMode('file');
        });
    });
})();
