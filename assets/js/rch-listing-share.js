/**
 * Listing Share button (includes/listing-share/listing-share.php).
 *
 * Panel: Text message, Email, WhatsApp, Facebook, Copy link, and "More apps"
 * (navigator.share → the phone's own share sheet) where the browser supports it.
 * The panel + backdrop are moved to a layer at the end of <body> so theme
 * containers (overflow:hidden, transform) can't clip or trap them.
 */
(function () {
  'use strict';

  var L10N = window.rchListingShareL10n || {};
  var PHONE = window.matchMedia ? window.matchMedia('(max-width: 640px)') : null;

  function isPhone() {
    return !!(PHONE && PHONE.matches);
  }

  // SMS links only where something can open them: touch devices and Apple desktops (Messages).
  function canSms() {
    var touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    var apple = /Mac|iPhone|iPad|iPod/.test(navigator.platform || navigator.userAgent || '');
    return touch || apple;
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.top = '-1000px';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      ta.setSelectionRange(0, text.length);
      var ok = false;
      try {
        ok = document.execCommand('copy');
      } catch (e) {
        ok = false;
      }
      document.body.removeChild(ta);
      if (ok) {
        resolve();
      } else {
        reject(new Error('copy'));
      }
    });
  }

  function init(root) {
    if (root.getAttribute('data-rch-share-ready')) {
      return;
    }
    root.setAttribute('data-rch-share-ready', '1');

    var toggle = root.querySelector('.rch-listing-share__toggle');
    var panel = root.querySelector('.rch-listing-share__panel');
    var backdrop = root.querySelector('.rch-listing-share__backdrop');
    if (!toggle || !panel) {
      return;
    }

    var url = root.getAttribute('data-url') || window.location.href;
    var title = root.getAttribute('data-title') || document.title;
    var text = root.getAttribute('data-text') || '';

    // Layer at the end of <body>, carrying the same tokens (style attr) as the button.
    var layer = document.createElement('div');
    layer.className = 'rch-listing-share rch-listing-share--layer';
    if (root.getAttribute('style')) {
      layer.setAttribute('style', root.getAttribute('style'));
    }
    if (backdrop) {
      layer.appendChild(backdrop);
    }
    layer.appendChild(panel);
    document.body.appendChild(layer);

    var status = panel.querySelector('.rch-listing-share__status');
    var copyBtn = panel.querySelector('[data-rch-share-copy]');
    var copyLabel = panel.querySelector('[data-rch-share-copy-label]');
    var copyDefault = copyLabel ? copyLabel.textContent : '';
    var nativeRow = panel.querySelector('[data-rch-share-native-row]');
    var nativeBtn = panel.querySelector('[data-rch-share-native]');
    var smsRow = panel.querySelector('[data-rch-share-net="sms"]');
    var copyTimer = null;

    var shareData = { title: title, text: text, url: url };
    if (nativeRow && navigator.share && (!navigator.canShare || navigator.canShare(shareData))) {
      nativeRow.hidden = false;
    }
    if (smsRow && !canSms() && smsRow.parentNode) {
      smsRow.parentNode.hidden = true;
    }

    function place() {
      if (isPhone()) {
        panel.style.top = '';
        panel.style.left = '';
        return;
      }
      var t = toggle.getBoundingClientRect();
      var l = layer.getBoundingClientRect();
      var width = panel.offsetWidth || 300;
      var left = t.left;
      var maxLeft = document.documentElement.clientWidth - width - 16;
      if (left > maxLeft) {
        left = Math.max(16, maxLeft);
      }
      panel.style.top = (t.bottom - l.top + 8) + 'px';
      panel.style.left = (left - l.left) + 'px';
    }

    function isOpen() {
      return !panel.hidden;
    }

    function open() {
      panel.hidden = false;
      if (backdrop) {
        backdrop.hidden = false;
      }
      toggle.setAttribute('aria-expanded', 'true');
      place();
      var first = panel.querySelector('.rch-listing-share__list a, .rch-listing-share__list button');
      if (first) {
        first.focus({ preventScroll: true });
      }
      document.addEventListener('keydown', onKey, true);
      document.addEventListener('click', onOutside, true);
      window.addEventListener('resize', place);
    }

    function close(restoreFocus) {
      if (!isOpen()) {
        return;
      }
      panel.hidden = true;
      if (backdrop) {
        backdrop.hidden = true;
      }
      toggle.setAttribute('aria-expanded', 'false');
      if (status) {
        status.textContent = '';
      }
      document.removeEventListener('keydown', onKey, true);
      document.removeEventListener('click', onOutside, true);
      window.removeEventListener('resize', place);
      if (restoreFocus) {
        toggle.focus({ preventScroll: true });
      }
    }

    function onKey(e) {
      if (e.key === 'Escape' || e.key === 'Esc') {
        e.preventDefault();
        close(true);
        return;
      }
      if (e.key === 'Tab') {
        // Keep focus inside the panel while it is open.
        var items = Array.prototype.filter.call(
          panel.querySelectorAll('a[href], button'),
          function (el) {
            return el.offsetParent !== null;
          }
        );
        if (!items.length) {
          return;
        }
        var first = items[0];
        var last = items[items.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    }

    function onOutside(e) {
      if (panel.contains(e.target) || toggle.contains(e.target)) {
        return;
      }
      close(false);
    }

    toggle.addEventListener('click', function (e) {
      e.preventDefault();
      if (isOpen()) {
        close(true);
      } else {
        open();
      }
    });

    Array.prototype.forEach.call(panel.querySelectorAll('[data-rch-share-close]'), function (el) {
      el.addEventListener('click', function () {
        close(true);
      });
    });
    if (backdrop) {
      backdrop.addEventListener('click', function () {
        close(true);
      });
    }

    // Leaving for another app: close the sheet so it is not still open on return.
    Array.prototype.forEach.call(panel.querySelectorAll('[data-rch-share-net]'), function (a) {
      a.addEventListener('click', function () {
        window.setTimeout(function () {
          close(false);
        }, 300);
      });
    });

    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        copyText(url).then(
          function () {
            copyBtn.classList.add('is-copied');
            if (copyLabel) {
              copyLabel.textContent = L10N.copied || 'Link copied';
            }
            if (status) {
              status.textContent = L10N.copied || 'Link copied';
            }
            window.clearTimeout(copyTimer);
            copyTimer = window.setTimeout(function () {
              copyBtn.classList.remove('is-copied');
              if (copyLabel) {
                copyLabel.textContent = copyDefault;
              }
            }, 2500);
          },
          function () {
            if (status) {
              status.textContent = L10N.copyFailed || 'Copy failed';
            }
          }
        );
      });
    }

    if (nativeBtn) {
      nativeBtn.addEventListener('click', function () {
        if (!navigator.share) {
          return;
        }
        navigator.share(shareData).then(
          function () {
            close(true);
          },
          function () {
            // AbortError = the visitor closed the sheet; keep our panel open.
          }
        );
      });
    }
  }

  function boot() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-rch-share]'), init);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
