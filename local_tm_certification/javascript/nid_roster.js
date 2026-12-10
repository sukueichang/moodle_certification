(function () {
  'use strict';

  function el(id) {
    return document.getElementById(id);
  }

  function text(node, value) {
    if (node) {
      node.textContent = value == null ? '' : String(value);
    }
  }

  function show(node, on) {
    if (!node) {
      return;
    }
    if (on) {
      node.removeAttribute('hidden');
    } else {
      node.setAttribute('hidden', 'hidden');
    }
  }

  function post(url, fields, done) {
    var body = [];
    Object.keys(fields).forEach(function (key) {
      body.push(encodeURIComponent(key) + '=' + encodeURIComponent(fields[key]));
    });
    fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.join('&')
    }).then(function (res) {
      return res.json();
    }).then(function (data) {
      done(null, data);
    }).catch(function () {
      done(true, null);
    });
  }

  window.AICC_NID_ROSTER = {
    init: function (cfg) {
      if (!cfg || !cfg.ajaxurl) {
        return;
      }
      var modal = el('aicc-nid-modal');
      var input = el('aicc-nid-input');
      var err = el('aicc-nid-error');
      var stepInput = el('aicc-nid-step-input');
      var stepPreview = el('aicc-nid-step-preview');
      var token = '';
      var userid = 0;
      var statusTarget = null;

      function close() {
        token = '';
        userid = 0;
        statusTarget = null;
        if (input) {
          input.value = '';
        }
        text(err, '');
        show(err, false);
        show(stepPreview, false);
        show(stepInput, true);
        if (modal) {
          modal.setAttribute('hidden', 'hidden');
        }
      }

      function fail(message) {
        text(err, message || cfg.strError);
        show(err, true);
      }

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && !modal.hasAttribute('hidden')) {
          close();
        }
      });

      document.addEventListener('click', function (e) {
        var open = e.target.closest ? e.target.closest('.aicc-nid-open') : null;
        if (open) {
          e.preventDefault();
          userid = parseInt(open.getAttribute('data-userid') || '0', 10);
          statusTarget = open.closest('tr') ? open.closest('tr').querySelector('.aicc-nid-status') : null;
          text(el('aicc-nid-name'), open.getAttribute('data-name') || '');
          text(el('aicc-nid-candidate'), open.getAttribute('data-candidate') || '');
          if (input) {
            input.value = '';
            input.focus();
          }
          text(err, '');
          show(err, false);
          show(stepPreview, false);
          show(stepInput, true);
          if (modal) {
            modal.removeAttribute('hidden');
          }
          return;
        }
        if (e.target && e.target.id === 'aicc-nid-modal') {
          close();
          return;
        }
        if (e.target.closest && e.target.closest('[data-aicc-nid-close]')) {
          e.preventDefault();
          close();
        }
      });

      var previewBtn = el('aicc-nid-preview');
      if (previewBtn) {
        previewBtn.addEventListener('click', function (e) {
          e.preventDefault();
          if (!userid || !input) {
            return;
          }
          post(cfg.ajaxurl, {
            sesskey: cfg.sesskey,
            naction: 'preview',
            sessionid: cfg.sessionid,
            userid: userid,
            nationalid: input.value
          }, function (hardFail, data) {
            if (hardFail || !data) {
              fail(cfg.strError);
              return;
            }
            if (!data.ok) {
              fail(data.error || cfg.strError);
              return;
            }
            token = data.token || '';
            text(el('aicc-nid-preview-name'), data.fullname || '');
            text(el('aicc-nid-preview-candidate'), data.candidateid || '');
            text(el('aicc-nid-preview-value'), data.nationalid || '');
            text(el('aicc-nid-preview-msg'), data.message || '');
            text(err, '');
            show(err, false);
            show(stepInput, false);
            show(stepPreview, true);
          });
        });
      }

      var backBtn = el('aicc-nid-back');
      if (backBtn) {
        backBtn.addEventListener('click', function (e) {
          e.preventDefault();
          token = '';
          show(stepPreview, false);
          show(stepInput, true);
          if (input) {
            input.focus();
          }
        });
      }

      var saveBtn = el('aicc-nid-save');
      if (saveBtn) {
        saveBtn.addEventListener('click', function (e) {
          e.preventDefault();
          if (!userid || !token) {
            fail(cfg.strExpired);
            return;
          }
          post(cfg.ajaxurl, {
            sesskey: cfg.sesskey,
            naction: 'confirm',
            sessionid: cfg.sessionid,
            userid: userid,
            token: token
          }, function (hardFail, data) {
            if (hardFail || !data) {
              fail(cfg.strError);
              return;
            }
            if (!data.ok) {
              fail(data.error || cfg.strError);
              return;
            }
            if (statusTarget) {
              statusTarget.textContent = cfg.strFilled;
              statusTarget.className = 'aicc-nid-status is-filled';
            }
            close();
          });
        });
      }
    }
  };
})();
