/*
 * The public site's shell behaviour. Small on purpose: every page is
 * server-rendered and works without this file. What it adds is a menu that
 * opens on a phone and videos that only download on a wide screen, once they
 * are on it.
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
     * until this decides it should be:
     *
     *   - 860px and wider, and no request for reduced motion: as a box scrolls
     *     into view a muted, looping, inline clip is laid over its poster and
     *     played; it pauses when it leaves, and again if the window narrows.
     *   - a phone, or reduced motion: the poster stays. No video is fetched.
     *
     * Muted + inline + playsinline is the only combination every browser
     * will play without a tap.
     */
    var boxes = document.querySelectorAll('[data-video]');
    var desk = window.matchMedia('(min-width: 860px)');
    var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function clipFor(box) {
        var video = box.querySelector('video');
        if (video) return video;

        var poster = box.querySelector('img');
        video = document.createElement('video');
        video.muted = true;
        video.defaultMuted = true;
        video.loop = true;
        video.playsInline = true;
        video.setAttribute('playsinline', '');
        video.setAttribute('muted', '');
        video.setAttribute('aria-hidden', 'true');
        video.preload = 'metadata';
        if (poster) video.poster = poster.currentSrc || poster.src;
        video.className = 'absolute inset-0 h-full w-full object-cover';
        video.src = box.getAttribute('data-video');
        box.appendChild(video);
        return video;
    }

    if (boxes.length && !still && 'IntersectionObserver' in window) {
        var visible = new Set();

        var watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                var box = entry.target;

                if (entry.isIntersecting) {
                    visible.add(box);
                    if (!desk.matches) return;
                    var playing = clipFor(box).play();
                    if (playing && playing.catch) playing.catch(function () {});
                } else {
                    visible.delete(box);
                    var video = box.querySelector('video');
                    if (video && !video.paused) video.pause();
                }
            });
        }, { threshold: 0.35 });

        boxes.forEach(function (box) { watcher.observe(box); });

        var onDesk = function (event) {
            boxes.forEach(function (box) {
                var video = box.querySelector('video');
                if (!event.matches) {
                    if (video && !video.paused) video.pause();
                } else if (visible.has(box)) {
                    var playing = clipFor(box).play();
                    if (playing && playing.catch) playing.catch(function () {});
                }
            });
        };
        if (desk.addEventListener) desk.addEventListener('change', onDesk);
    }
})();
