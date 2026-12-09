/**
 * AICC login — account query / CAPTCHA / password reset (uses api/v1 contract).
 * Does not implement auth; password reset only via resetToken API.
 */
(function () {
    'use strict';

    function $(id) {
        return document.getElementById(id);
    }

    function cfg() {
        return window.AICC_LOGIN || {};
    }

    function str(key) {
        var s = (cfg().strings || {})[key];
        return s || key;
    }

    function apiFetch(url, opts) {
        opts = opts || {};
        opts.credentials = 'same-origin';
        opts.headers = opts.headers || {};
        if (opts.json) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(opts.json);
            delete opts.json;
        }
        return fetch(url, opts).then(function (r) {
            if (r.status === 404) {
                return { ok: false, code: 'captcha_failed', message: 'captcha image missing' };
            }
            return r.json().then(function (body) {
                body._http = r.status;
                return body;
            });
        });
    }

    var state = {
        status: null,
        captchaToken: null,
        sesskey: null,
        endpoints: null
    };

    function ensureStatus() {
        if (state.status) {
            return Promise.resolve(state.status);
        }
        return apiFetch(cfg().statusUrl).then(function (st) {
            state.status = st;
            state.sesskey = st.sesskey;
            state.endpoints = st.endpoints || {};
            return st;
        });
    }

    function issueCaptcha() {
        return ensureStatus().then(function () {
            var url = state.endpoints.captcha + (state.endpoints.captcha.indexOf('?') >= 0 ? '&' : '?') + 'action=issue';
            return apiFetch(url).then(function (res) {
                if (res.sesskey) {
                    state.sesskey = res.sesskey;
                }
                state.captchaToken = res.token;
                var img = $('aicc-lq-captcha-img');
                if (img && res.imageUrl) {
                    img.src = res.imageUrl;
                    img.alt = str('captcha');
                }
                var input = $('aicc-lq-captcha-input');
                if (input) {
                    input.value = '';
                }
                return res;
            });
        });
    }

    function openModal() {
        var modal = $('aicc-login-modal');
        if (!modal) {
            return;
        }
        // Do not open when U22 public lookup is off (entry should already be hidden).
        if (cfg().queryEnabled === false) {
            return;
        }
        // Always refresh status when opening (privacy ack / master switch may change).
        state.status = null;
        modal.hidden = false;
        modal.innerHTML =
            '<div class="aicc-login-modal__panel">' +
            '<div class="aicc-login-modal__head">' +
            '<h2 id="aicc-login-modal-title">' + escapeHtml(str('queryTitle')) + '</h2>' +
            '<button type="button" class="aicc-btn aicc-btn--ghost aicc-btn--sm" id="aicc-lq-close">' +
            escapeHtml(str('close')) + '</button></div>' +
            '<p class="aicc-login-modal__hint">' + escapeHtml(str('privacy')) + '</p>' +
            '<p class="aicc-login-modal__hint">' + escapeHtml(str('queryHint')) + '</p>' +
            '<div id="aicc-lq-body"></div></div>';
        $('aicc-lq-close').onclick = closeModal;
        modal.onclick = function (e) {
            if (e.target === modal) {
                closeModal();
            }
        };
        ensureStatus().then(function (st) {
            if (!st.enabled) {
                // Safety net: hide entry; do not invite bypass messaging as a primary UX.
                closeModal();
                hideQueryEntry();
                return null;
            }
            renderForm();
            if (st.captchaEnabled) {
                return issueCaptcha();
            }
            return st;
        }).catch(function () {
            var body = $('aicc-lq-body');
            if (body) {
                body.innerHTML = '<div class="aicc-alert aicc-alert--error">API error</div>';
            }
        });
    }

    function hideQueryEntry() {
        var q = $('aicc-login-open-query');
        var f = $('aicc-login-forgot');
        if (q && q.parentNode) {
            q.parentNode.style.display = 'none';
        }
        if (f) {
            f.style.display = 'none';
        }
    }

    function closeModal() {
        var modal = $('aicc-login-modal');
        if (modal) {
            modal.hidden = true;
            modal.innerHTML = '';
        }
    }

    function renderForm() {
        var st = state.status || {};
        var methods = [];
        if (st.emailEnabled) {
            methods.push('<option value="email">' + escapeHtml(str('methodEmail')) + '</option>');
        }
        if (st.nationalIdEnabled) {
            methods.push('<option value="nationalid">' + escapeHtml(str('methodNid')) + '</option>');
        }
        if (!methods.length) {
            $('aicc-lq-body').innerHTML = '<div class="aicc-alert aicc-alert--warn">' +
                escapeHtml(str('featureOff')) + '</div>';
            return;
        }
        $('aicc-lq-body').innerHTML =
            '<div class="aicc-login__field"><label for="aicc-lq-method">' + escapeHtml(str('methodLabel')) + '</label>' +
            '<select id="aicc-lq-method" class="aicc-login__input">' + methods.join('') + '</select></div>' +
            '<div class="aicc-login__field"><label for="aicc-lq-value">' + escapeHtml(str('queryValue')) + '</label>' +
            '<input id="aicc-lq-value" class="aicc-login__input" type="text" autocomplete="off" /></div>' +
            (st.captchaEnabled
                ? ('<div class="aicc-login__field"><label>' + escapeHtml(str('captcha')) + '</label>' +
                    '<div class="aicc-login-captcha">' +
                    '<img id="aicc-lq-captcha-img" alt="" />' +
                    '<button type="button" class="aicc-btn aicc-btn--ghost aicc-btn--sm" id="aicc-lq-captcha-refresh">' +
                    escapeHtml(str('refreshCaptcha')) + '</button></div>' +
                    '<input id="aicc-lq-captcha-input" class="aicc-login__input" type="text" autocomplete="off" /></div>')
                : '') +
            '<button type="button" class="aicc-btn aicc-btn--primary" id="aicc-lq-search">' +
            escapeHtml(str('search')) + '</button>' +
            '<div id="aicc-lq-msg"></div><div id="aicc-lq-results"></div>';
        if ($('aicc-lq-captcha-refresh')) {
            $('aicc-lq-captcha-refresh').onclick = function () { issueCaptcha(); };
        }
        $('aicc-lq-search').onclick = doSearch;
    }

    function doSearch() {
        var method = $('aicc-lq-method').value;
        var value = ($('aicc-lq-value').value || '').trim();
        var captchaInput = $('aicc-lq-captcha-input') ? $('aicc-lq-captcha-input').value : '';
        var msg = $('aicc-lq-msg');
        msg.innerHTML = '';
        ensureStatus().then(function () {
            return apiFetch(state.endpoints.accountQuery, {
                method: 'POST',
                json: {
                    method: method,
                    value: value,
                    captchaToken: state.captchaToken || '',
                    captchaInput: captchaInput,
                    sesskey: state.sesskey
                }
            });
        }).then(function (res) {
            if (res._http === 403 || res.code === 'sesskey_invalid') {
                state.status = null;
                msg.innerHTML = '<div class="aicc-alert aicc-alert--warn">Session expired — retry</div>';
                return ensureStatus().then(issueCaptcha);
            }
            if (!res.ok) {
                msg.innerHTML = '<div class="aicc-alert aicc-alert--error">' +
                    escapeHtml(res.message || res.code || 'error') + '</div>';
                if (res.code === 'captcha_failed') {
                    return issueCaptcha();
                }
                return null;
            }
            renderResults(res);
            return issueCaptcha();
        }).catch(function () {
            msg.innerHTML = '<div class="aicc-alert aicc-alert--error">Request failed</div>';
        });
    }

    function renderResults(res) {
        var box = $('aicc-lq-results');
        if (!res.resultCount) {
            box.innerHTML = '<div class="aicc-alert aicc-alert--info">' + escapeHtml(str('empty')) + '</div>';
            return;
        }
        var html = '';
        if (res.resultCount === 50) {
            html += '<div class="aicc-alert aicc-alert--warn">' + escapeHtml(str('incomplete50')) + '</div>';
        }
        (res.results || []).forEach(function (row) {
            html += '<div class="aicc-login-result-card">';
            html += '<div class="aicc-login-result-card__name">' + escapeHtml(row.fullName || '') + '</div>';
            html += '<div class="aicc-login-result-card__email">' + escapeHtml(row.email || '') + '</div>';
            if (row.accountStatus === 'suspended') {
                html += '<div class="aicc-alert aicc-alert--warn">' + escapeHtml(str('suspended')) + '</div>';
            }
            html += '<div class="aicc-login-result-card__certs"><strong>' + escapeHtml(str('certs')) + '</strong>';
            if (!row.certificates || !row.certificates.length) {
                html += '<div>' + escapeHtml(str('noCerts')) + '</div>';
            } else {
                row.certificates.forEach(function (c) {
                    html += '<div>' + escapeHtml(c.name || '') + ' · ' + escapeHtml(c.acquiredAt || '') + '</div>';
                });
            }
            html += '</div>';
            if (row.passwordResetAllowed && row.resetToken) {
                html += '<button type="button" class="aicc-btn aicc-btn--ghost aicc-btn--sm aicc-lq-reset" data-token="' +
                    escapeAttr(row.resetToken) + '">' + escapeHtml(str('forgot')) + '</button>';
            }
            html += '</div>';
        });
        box.innerHTML = html;
        var buttons = box.querySelectorAll('.aicc-lq-reset');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].onclick = function (ev) {
                confirmReset(ev.currentTarget.getAttribute('data-token'));
            };
        }
    }

    function confirmReset(token) {
        if (!token) {
            return;
        }
        if (!window.confirm(str('resetConfirm'))) {
            return;
        }
        ensureStatus().then(function () {
            return apiFetch(state.endpoints.passwordReset, {
                method: 'POST',
                json: { resetToken: token, sesskey: state.sesskey }
            });
        }).then(function (res) {
            window.alert(str('resetAccepted'));
            // Always treat as accepted per contract (no account enumeration).
            return res;
        });
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function escapeAttr(s) {
        return escapeHtml(s).replace(/`/g, '');
    }

    function bindPasswordToggle(root) {
        var scope = root || document;
        var buttons = scope.querySelectorAll('[data-aicc-toggle-pw]');
        for (var i = 0; i < buttons.length; i++) {
            (function (btn) {
                btn.addEventListener('click', function () {
                    var id = btn.getAttribute('data-aicc-toggle-pw');
                    var input = $(id);
                    if (!input) {
                        return;
                    }
                    var show = input.type === 'password';
                    input.type = show ? 'text' : 'password';
                    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                    btn.textContent = show ? str('hidePassword') : str('showPassword');
                });
            })(buttons[i]);
        }
    }

    window.AICC_LOGIN_BOOT = function () {
        var btn = $('aicc-login-open-query');
        var forgot = $('aicc-login-forgot');
        if (cfg().queryEnabled === false) {
            hideQueryEntry();
        } else {
            if (btn) {
                btn.onclick = openModal;
            }
            if (forgot) {
                forgot.onclick = openModal;
            }
            // Re-check live status (privacy ack / master switch may change without page rebuild).
            ensureStatus().then(function (st) {
                if (!st || !st.enabled) {
                    hideQueryEntry();
                    window.AICC_LOGIN.queryEnabled = false;
                } else {
                    window.AICC_LOGIN.queryEnabled = true;
                    window.AICC_LOGIN.emailEnabled = !!st.emailEnabled;
                    window.AICC_LOGIN.nationalIdEnabled = !!st.nationalIdEnabled;
                }
            }).catch(function () { /* keep server-rendered gate */ });
        }
        bindPasswordToggle(document);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            if (window.AICC_LOGIN_BOOT) {
                window.AICC_LOGIN_BOOT();
            }
        });
    } else if (window.AICC_LOGIN) {
        window.AICC_LOGIN_BOOT();
    }
})();
