/**
 * [rch_deals]: show the right thing for the visitor's sign-in state.
 *
 * <rechat-deals> renders nothing for a signed-out visitor, so the wrapper carries
 * data-state (loading | signed-out | signed-in | unavailable) and the CSS shows the
 * prompt, the account bar or a notice. The state is read from the SDK's own
 * <rechat-login-button> ("Sign Out <email>" once the session is confirmed), which
 * also covers expired sessions and signing in or out in another tab.
 */
(function () {
  'use strict';

  var TOKEN_PREFIX = 'rechat-portal-token:';
  var SDK_TIMEOUT = 15000;
  var SESSION_TIMEOUT = 8000;
  var UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

  function hasStoredToken() {
    try {
      return Object.keys(window.localStorage).some(function (key) {
        return key.indexOf(TOKEN_PREFIX) === 0;
      });
    } catch (e) {
      return false;
    }
  }

  function init(wrap) {
    var user = wrap.querySelector('.rch-deals__user');
    var deals = wrap.querySelector('rechat-deals');
    var portalReady = false;
    var sessionTimedOut = false;

    function unavailable(reason) {
      wrap.setAttribute('data-reason', reason);
      wrap.setAttribute('data-state', 'unavailable');
    }

    function update() {
      if (!portalReady) {
        return;
      }
      var button = wrap.querySelector('.rechat-login-button__trigger');
      var match = button && /^Sign Out\s*(.*)$/i.exec(button.getAttribute('title') || '');
      var state = 'signed-out';

      if (match) {
        state = 'signed-in';
      } else if (!button || (hasStoredToken() && !sessionTimedOut)) {
        // Returning client: wait for the session check, don't flash the prompt.
        state = 'loading';
      }

      var label = match && match[1] ? 'Signed in as ' + match[1] : '';
      if (user.textContent !== label) {
        user.textContent = label;
      }
      if (wrap.getAttribute('data-state') !== state) {
        wrap.setAttribute('data-state', state);
        if (state !== 'signed-in') {
          wrap.removeAttribute('data-error');
        }
      }
    }

    // ?deal_id=<UUID> opens one deal (links in emails).
    var requested = new URLSearchParams(window.location.search).get('deal_id');
    if (requested && UUID.test(requested)) {
      deals.setAttribute('deal_id', requested);
    }

    // On a failed request the SDK shows "No deals yet"; say what really happened.
    window.addEventListener('rechat-error', function (e) {
      if (e.detail && e.detail.source === 'deals' && !deals.hasAttribute('deal_id')) {
        wrap.setAttribute('data-error', '');
      }
    });
    window.addEventListener('rechat-deals:fetched', function () {
      wrap.removeAttribute('data-error');
    });

    var sdkTimer = window.setTimeout(function () {
      unavailable('sdk');
    }, SDK_TIMEOUT);

    window.customElements.whenDefined('rechat-root').then(function () {
      window.clearTimeout(sdkTimer);
      if (!window.customElements.get('rechat-deals')) {
        unavailable('sdk');
        return;
      }
      new window.Rechat.Sdk().Ready.then(function () {
        portalReady = true;
        new MutationObserver(update).observe(wrap.querySelector('.rch-deals__account'), {
          childList: true,
          subtree: true,
          attributes: true,
          attributeFilter: ['title']
        });
        update();

        // An expired session only removes the stored token (no event, no DOM change),
        // so poll until the first check is settled.
        var started = Date.now();
        var poll = window.setInterval(function () {
          sessionTimedOut = Date.now() - started > SESSION_TIMEOUT;
          update();
          if (sessionTimedOut || wrap.getAttribute('data-state') !== 'loading') {
            window.clearInterval(poll);
          }
        }, 250);
      }, function () {
        unavailable('portal');
      });
    });
  }

  function start() {
    document.querySelectorAll('.rch-deals').forEach(init);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
