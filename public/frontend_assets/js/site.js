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
     * "Watch the work" arrives as four poster images (partials/video-grid),
     * each box carrying its clip's URL in data-video. Nothing is a <video>
     * until this decides it should be: as a box scrolls into view, a muted,
     * looping, inline clip is laid over its poster and played; it pauses
     * when it leaves. On every screen — phones included (the shop's call,
     * 14 Nov 2026) — except for anybody who asked their system for reduced
     * motion, who keeps the posters.
     *
     * Safari is the strict one, so the clip is built the way it insists on:
     * muted and playsinline as ATTRIBUTES, set before the source. Even then
     * an iPhone in Low Power Mode, or Safari set to "Never Auto-Play",
     * refuses — so a refused clip is retried on the visitor's first tap
     * anywhere, and until then the poster simply stays.
     */
    var boxes = document.querySelectorAll('[data-video]');
    var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function clipFor(box) {
        var video = box.querySelector('video');
        if (video) return video;

        var poster = box.querySelector('img');
        video = document.createElement('video');
        video.setAttribute('muted', '');
        video.setAttribute('playsinline', '');
        video.setAttribute('webkit-playsinline', '');
        video.setAttribute('loop', '');
        video.setAttribute('preload', 'metadata');
        video.setAttribute('aria-hidden', 'true');
        video.muted = true;
        video.defaultMuted = true;
        video.playsInline = true;
        if (poster) video.setAttribute('poster', poster.currentSrc || poster.src);
        video.className = 'absolute inset-0 h-full w-full object-cover';
        video.src = box.getAttribute('data-video');
        box.appendChild(video);
        return video;
    }

    if (boxes.length && !still && 'IntersectionObserver' in window) {
        var visible = new Set();
        var refused = false;

        var start = function (box) {
            var video = clipFor(box);
            var playing = video.play();
            if (playing && playing.catch) {
                playing.catch(function () {
                    // Blocked (Low Power Mode, "Never Auto-Play"): the poster
                    // stays, and the first tap anywhere tries again.
                    if (!refused) {
                        refused = true;
                        ['touchend', 'click', 'keydown'].forEach(function (type) {
                            document.addEventListener(type, retry, { capture: true, once: true });
                        });
                    }
                });
            }
        };

        var retry = function () {
            refused = false;
            visible.forEach(start);
        };

        var watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                var box = entry.target;

                if (entry.isIntersecting) {
                    visible.add(box);
                    start(box);
                } else {
                    visible.delete(box);
                    var video = box.querySelector('video');
                    if (video && !video.paused) video.pause();
                }
            });
        }, { threshold: 0.35 });

        boxes.forEach(function (box) { watcher.observe(box); });
    }
})();
