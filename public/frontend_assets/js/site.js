/*
 * The public site's shell behaviour. Small on purpose: every page is
 * server-rendered and works without this file. What it adds is a menu that
 * opens on a phone and videos that only download once they are on screen.
 *
 * Loaded with `defer` on every page, fingerprinted by App\Support\Asset.
 */
(function () {
    'use strict';

    // ---------- the phone menu ----------

    var toggle = document.querySelector('[data-menu-toggle]');
    var menu = document.getElementById('site-menu');

    if (toggle && menu) {
        var label = toggle.querySelector('[data-menu-label]');

        function setOpen(open) {
            menu.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (label) label.textContent = open ? '✕' : 'MENU';
        }

        toggle.addEventListener('click', function () {
            setOpen(menu.hidden);
        });

        // Following a link inside the menu closes it — the page behind may
        // be the same page (#barbers) and the menu would otherwise cover it.
        menu.addEventListener('click', function (event) {
            if (event.target.closest('a')) setOpen(false);
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !menu.hidden) {
                setOpen(false);
                toggle.focus();
            }
        });

        // Grown past the breakpoint with the menu open: the desktop nav takes
        // over, so the phone menu must not be left hanging open underneath.
        var wide = window.matchMedia('(min-width: 860px)');
        var onWide = function (event) { if (event.matches) setOpen(false); };
        if (wide.addEventListener) wide.addEventListener('change', onWide);
    }

    // ---------- videos ----------

    /*
     * "Watch the work" is four portrait clips below the fold. Each is
     * preload="none" with a poster, so the page costs four small images until
     * someone scrolls down — and only then does a clip load and play.
     *
     * Muted, looped, inline: the only combination every mobile browser will
     * autoplay. Anyone who asked their system for less motion gets the posters
     * and a control bar, and nothing moves by itself.
     */
    var clips = document.querySelectorAll('video[data-autoplay]');
    var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (clips.length) {
        if (still || !('IntersectionObserver' in window)) {
            clips.forEach(function (video) { video.controls = true; });
        } else {
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    var video = entry.target;

                    if (entry.isIntersecting) {
                        video.muted = true;
                        var playing = video.play();
                        if (playing && playing.catch) playing.catch(function () { video.controls = true; });
                    } else if (!video.paused) {
                        video.pause();
                    }
                });
            }, { threshold: 0.35 });

            clips.forEach(function (video) { observer.observe(video); });
        }
    }
})();
