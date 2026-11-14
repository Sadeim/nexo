/*
 * The background music: on by itself, until the visitor turns it off.
 *
 * THE RULES
 *   - On by default (the shop's call, 14 Nov 2026 — the design started it
 *     the same way). A browser will not play sound before the visitor has
 *     touched the page, so it tries on load and, when the browser says no,
 *     starts on the visitor's first tap, click or key press anywhere. Nothing
 *     downloads before that (the <audio> is preload="none").
 *   - The speaker turns it off, and off is remembered (localStorage) — that
 *     visitor never hears it start by itself again until they turn it on.
 *   - On is remembered with the position, so the next page carries on where
 *     this one was rather than starting the loop again.
 *   - Somebody who asked their system for reduced motion never gets it
 *     started for them: the speaker shows off, and only their own tap on it
 *     plays.
 *   - Quiet, looped. The quiet is in the file (about -15 dBFS peak), because
 *     iPhones ignore a page's volume setting.
 *   - Never on the booking form's details step and after (step 4+: the phone
 *     number, the confirm). It pauses there and the speakers go away; going
 *     back to an earlier step brings it back if it was on.
 *
 * Loaded only by partials/music, on public pages.
 */
(function () {
    'use strict';

    var audio = document.querySelector('audio[data-site-music]');
    var toggles = Array.prototype.slice.call(document.querySelectorAll('[data-music-toggle]'));
    if (!audio || !toggles.length) return;

    // v2 since the music became on-by-default (14 Nov 2026). The first
    // version saved its state as every page closed — "off" included, for
    // visitors who had never touched the speaker — so under the old key
    // everybody who had visited would look like somebody who turned it off.
    // Only an "off" chosen under this key counts.
    var KEY = 'nexo.music.v2';
    // Every event a browser counts as the visitor activating the page: a
    // mouse press, a finger lifting from a tap, a key.
    var GESTURES = ['pointerdown', 'pointerup', 'touchend', 'click', 'keydown'];
    // The file is already quiet (scripts/render-music.mjs): iPhones ignore
    // this property, so the level lives in the file and is the same on every
    // device.
    var VOLUME = 1;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function read() {
        try {
            var saved = JSON.parse(localStorage.getItem(KEY) || 'null');
            return saved && typeof saved === 'object' ? saved : { on: true, t: 0 };
        } catch (e) {
            return { on: true, t: 0 };
        }
    }

    function write() {
        try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* private mode: this page only */ }
    }

    try { localStorage.removeItem('nexo.music'); } catch (e) { /* the old key; nothing to tidy */ }

    var state = read();
    var blocked = false;     // the booking form's step 4+
    var waiting = null;      // the "first tap" listener, while armed
    var seekArmed = false;   // the resume-from-position seek, once per page
    var seeking = false;     // resuming: the saved position is not this page's yet

    function show(playing) {
        toggles.forEach(function (button) {
            button.setAttribute('aria-pressed', playing ? 'true' : 'false');
            button.setAttribute('aria-label', playing ? 'Pause music' : 'Play music');
        });
    }

    // Resume from the saved position once the file's length is known. The
    // loop is 32 s, so any saved time folds back into it.
    //
    // A server that answers byte ranges (this host does) can seek at once; one
    // that does not can only seek inside what has downloaded, so the seek is
    // tried again as the file arrives — it is small, so not for long.
    function seekOnce() {
        var t = Number(state.t) || 0;
        if (!t) return;

        var target = null;
        var events = ['loadedmetadata', 'progress', 'canplaythrough'];

        var go = function (event) {
            if (!audio.duration || !isFinite(audio.duration)) return;
            if (target === null) target = t % audio.duration;
            if (Math.abs(audio.currentTime - target) < 1) return done();

            var seekable = audio.seekable;
            if (seekable && seekable.length && seekable.end(seekable.length - 1) >= target) {
                audio.currentTime = target;
                if (Math.abs(audio.currentTime - target) < 1) return done();
            }

            // All of it here and still not seekable: this server cannot
            // seek. Play on from where it is.
            if (event && event.type === 'canplaythrough') done();
        };
        var done = function () {
            seeking = false;
            events.forEach(function (type) { audio.removeEventListener(type, go); });
        };

        // Until the seek lands, the saved position is the right one — not the
        // 0.2 s this page has played so far.
        seeking = true;
        events.forEach(function (type) { audio.addEventListener(type, go); });
        if (audio.readyState >= 1) go();
    }

    function play() {
        if (blocked) return;
        audio.volume = VOLUME;
        audio.loop = true;
        if (!seekArmed) { seekArmed = true; seekOnce(); }
        var started = audio.play();
        if (started && started.then) {
            started.then(function () { show(true); disarm(); }, function () { show(false); arm(); });
        } else {
            show(true);
        }
    }

    function pause() {
        audio.pause();
        show(false);
        save();
    }

    function save() {
        if (audio.currentTime && !seeking) state.t = audio.currentTime;
        write();
    }

    // The browser refused to start by itself: start on the first gesture
    // anywhere — except on a speaker, which handles its own tap (a tap there
    // while it is waiting turns it on, which is what the visitor meant).
    function arm() {
        if (waiting || !state.on || reduce || blocked) return;
        // Every gesture tries, until one works: a finger on a phone sends
        // pointerdown first and Safari only counts the lift (touchend, click)
        // as the visitor's, so the listener stays until the music is
        // actually playing — play() succeeding is what takes it away.
        waiting = function (event) {
            if (event.target.closest && event.target.closest('[data-music-toggle]')) return;
            if (state.on && audio.paused && !blocked) play();
        };
        GESTURES.forEach(function (type) {
            document.addEventListener(type, waiting, true);
        });
    }

    function disarm() {
        if (!waiting) return;
        GESTURES.forEach(function (type) {
            document.removeEventListener(type, waiting, true);
        });
        waiting = null;
    }

    toggles.forEach(function (button) {
        button.addEventListener('click', function () {
            if (audio.paused) {
                state.on = true;
                write();
                play();
            } else {
                state.on = false;
                pause();
                disarm();
            }
        });
    });

    // Keep the position as it plays (every few seconds, not every frame) and
    // as the page goes away.
    var lastSaved = 0;
    audio.addEventListener('timeupdate', function () {
        if (Date.now() - lastSaved > 2000) { lastSaved = Date.now(); save(); }
    });
    window.addEventListener('pagehide', save);
    document.addEventListener('visibilitychange', function () { if (document.hidden) save(); });

    // ---------- the booking form: quiet from step 4 ----------

    var steps = Array.prototype.slice.call(document.querySelectorAll('section[data-step]'));

    function checkStep() {
        var current = steps.filter(function (section) { return !section.hidden; })[0];
        // No step showing (mid-change): nothing to decide yet.
        if (!current) return;
        var step = Number(current.getAttribute('data-step'));
        var wasBlocked = blocked;
        blocked = step >= 4;

        toggles.forEach(function (button) { button.hidden = blocked; });

        if (blocked && !wasBlocked) {
            disarm();
            if (!audio.paused) { audio.pause(); save(); }
            show(false);
        } else if (!blocked && wasBlocked && state.on && !reduce) {
            play();
        }
    }

    if (steps.length && 'MutationObserver' in window) {
        var observer = new MutationObserver(checkStep);
        steps.forEach(function (section) { observer.observe(section, { attributes: true, attributeFilter: ['hidden'] }); });
        checkStep();
    }

    // ---------- this page ----------

    show(false);
    if (state.on && !reduce && !blocked) play();
})();
