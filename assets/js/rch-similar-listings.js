/**
 * "More Homes Like This": fetch the cards after the page has loaded, reveal the section
 * when there are any, and drive the prev / next arrows of the scroll-snap row.
 */
(function () {
    'use strict';

    function setupNav(wrap, track) {
        var nav = wrap.querySelector('[data-rch-similar-nav]');
        var prev = wrap.querySelector('[data-rch-similar-prev]');
        var next = wrap.querySelector('[data-rch-similar-next]');
        if (!nav || !prev || !next) { return; }

        function update() {
            var max = track.scrollWidth - track.clientWidth;
            nav.hidden = max <= 4;
            prev.disabled = track.scrollLeft <= 4;
            next.disabled = track.scrollLeft >= max - 4;
        }
        function page(dir) {
            var item = track.querySelector('.rch-similar__item');
            var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
            var step = item ? item.getBoundingClientRect().width + gap : track.clientWidth;
            var perView = Math.max(1, Math.floor((track.clientWidth + gap) / step));
            track.scrollBy({ left: dir * step * perView, behavior: 'smooth' });
        }

        prev.addEventListener('click', function () { page(-1); });
        next.addEventListener('click', function () { page(1); });
        track.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);
        update();
    }

    function load(wrap) {
        var url = wrap.getAttribute('data-endpoint');
        var track = wrap.querySelector('[data-rch-similar-list]');
        if (!url || !track || !window.fetch) { return; }

        fetch(url, { headers: { Accept: 'application/json' } })
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (data) {
                if (!data || !data.count || !data.html) { return; }
                track.innerHTML = data.html;
                wrap.hidden = false;
                setupNav(wrap, track);
            })
            .catch(function () { /* no section */ });
    }

    function boot() {
        var wraps = document.querySelectorAll('[data-rch-similar]');
        if (!wraps.length) { return; }
        var run = function () { wraps.forEach(load); };
        // After the page (photos, SDK) has loaded: the section sits at the end.
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(run, { timeout: 2000 });
        } else {
            setTimeout(run, 300);
        }
    }

    if (document.readyState === 'complete') {
        boot();
    } else {
        window.addEventListener('load', boot);
    }
})();
