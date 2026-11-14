/**
 * The booking page, /book.
 *
 * This file IS booking.js, moved: the modal's script, carried over to a page
 * with four steps instead of a dialog with two. What the modal learnt the
 * hard way is kept, and each inherited piece is marked where it sits:
 *
 *   - the server is the only thing that knows which slots exist and which
 *     are free; this file renders what it is given and never builds a time
 *     grid of its own (booking.js's first job was undoing one that did);
 *   - a slower slot reply never overwrites a newer one;
 *   - the +1 phone formatter that keeps the caret where the person is typing;
 *   - the number remembered on this device, and the consent box never;
 *   - digits only, to both endpoints;
 *   - two different 422s with two different remedies, and 429;
 *   - the Google Ads conversion reported BEFORE anything is reset.
 *
 * The endpoints are the modal's three — identify, available-slots, store —
 * and none of them changed. The page posts exactly what the modal posted.
 */
(function () {
    'use strict';

    const config = window.NexoBook || {};
    const app = document.getElementById('book-app');
    if (!app) return;

    // ---------- transport ----------

    /*
     * A small stand-in for axios, which the modal loaded from a CDN on every
     * page. Same shape — response.data, error.response.status — so the code
     * inherited from booking.js reads exactly as it did, and the page loads
     * no third-party script to send three requests.
     */
    const csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function request(method, url, body, params) {
        let target = url;

        if (params) {
            const query = new URLSearchParams(params).toString();
            if (query) target += (url.indexOf('?') === -1 ? '?' : '&') + query;
        }

        const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (body) {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = csrf;
        }

        return fetch(target, {
            method: method,
            credentials: 'same-origin',
            headers: headers,
            body: body ? JSON.stringify(body) : undefined
        }).then(function (res) {
            return res.text().then(function (text) {
                let data = {};
                try { data = text ? JSON.parse(text) : {}; } catch (e) { data = {}; }

                const response = { status: res.status, data: data };
                if (res.ok) return response;

                const error = new Error('HTTP ' + res.status);
                error.response = response;
                throw error;
            });
        });
    }

    const http = {
        get: function (url, options) { return request('GET', url, null, options && options.params); },
        post: function (url, body) { return request('POST', url, body); }
    };

    // ---------- the phone (inherited from booking.js) ----------

    const phoneInput = document.getElementById('book-phone');
    const consentBox = document.getElementById('book-consent');

    /*
     * The last number used on this device.
     *
     * A returning customer should not have to type it again. Every access is
     * wrapped: localStorage throws outright in a Safari private window, and
     * comes back empty whenever site data has been cleared, so the page has
     * to work exactly as well without it.
     */
    const REMEMBERED = 'nexo.booking.phone';

    // Stored as the bare ten digits, so a change to how numbers are
    // displayed never has to migrate what is already on somebody's phone.
    function remember(value) {
        try { window.localStorage.setItem(REMEMBERED, nationalDigits(value)); } catch (e) { /* not worth a broken form */ }
    }

    function remembered() {
        try { return window.localStorage.getItem(REMEMBERED) || ''; } catch (e) { return ''; }
    }

    /**
     * The ten national digits, from anything a person might type or paste.
     *
     * The country code is fixed and shown beside the field, so it is never
     * part of the value — but people paste what their contacts app gives
     * them, which is "+1 773-814-9061" as often as not. Eleven digits
     * beginning with 1 is the same number as the last ten; anything longer
     * is truncated rather than refused, because a trailing extension or a
     * stray character should not cost somebody their booking.
     */
    function nationalDigits(value) {
        let digits = String(value || '').replace(/\D+/g, '');

        if (digits.length === 11 && digits.charAt(0) === '1') {
            digits = digits.slice(1);
        }

        return digits.slice(0, 10);
    }

    /** (773) 814-9061, growing as the digits arrive. */
    function pretty(value) {
        const d = nationalDigits(value);

        if (d.length <= 3) return d;
        if (d.length <= 6) return '(' + d.slice(0, 3) + ') ' + d.slice(3);

        return '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6);
    }

    /**
     * Reformat as they type, without the caret jumping to the end.
     *
     * The brackets and the dash are inserted around the digits, so the only
     * stable thing to anchor the caret to is how many digits precede it.
     * Count them before, count them back afterwards.
     */
    function reformatPhone() {
        const start = phoneInput.selectionStart;
        const atEnd = start === null || start >= phoneInput.value.length;
        const digitsBefore = String(phoneInput.value.slice(0, start || 0)).replace(/\D+/g, '').length;

        const formatted = pretty(phoneInput.value);

        if (formatted === phoneInput.value) {
            return;
        }

        phoneInput.value = formatted;

        if (atEnd) {
            return;
        }

        let position = 0;
        let seen = 0;

        while (position < formatted.length && seen < digitsBefore) {
            if (/\d/.test(formatted.charAt(position))) seen++;
            position++;
        }

        try {
            phoneInput.setSelectionRange(position, position);
        } catch (e) {
            // Some browsers refuse this on a tel input; the value is still
            // right, and the caret lands at the end.
        }
    }

    // ---------- where we are ----------

    const NAMES = ['Service', 'Barber', 'Date & time', 'Your details', 'Confirmed'];

    const state = {
        step: 1,
        // The number identify last accepted. Posted with the booking so the
        // server identifies the same customer from both requests.
        identifiedPhone: '',
        identifying: null,
        submitting: false
    };

    const $ = function (selector, root) { return (root || document).querySelector(selector); };
    const $$ = function (selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); };

    const sections = $$('[data-step]', app);
    const nextButtons = $$('[data-next]');
    const backButton = $('[data-back]', app);
    const stepLine = $('[data-step-line]', app);
    const slotsBox = $('[data-slots]', app);
    const slotsHint = $('[data-slots-hint]', app);
    const takenBox = $('[data-error-taken]', app);
    const busyBox = $('[data-error-busy]', app);
    const detailsError = $('[data-details-error]', app);

    function checked(name) {
        return $('input[name="' + name + '"]:checked', app);
    }

    function service() { return checked('service'); }
    function barber() { return checked('barber'); }
    function date() { return checked('date'); }
    function time() { return checked('time'); }

    function serviceId() { const s = service(); return s ? s.value : ''; }
    // Empty string means "any available barber"; the server wants null.
    function barberId() { const b = barber(); return b ? b.value : ''; }

    /** Is this step's question answered? */
    function answered(step) {
        if (step === 1) return !!service();
        if (step === 2) return !!barber();
        if (step === 3) return !!date() && !!time();
        if (step === 4) {
            return nationalDigits(phoneInput.value).length === 10
                && document.getElementById('book-first-name').value.trim() !== '';
        }
        return false;
    }

    // ---------- moving between steps ----------

    function go(step, options) {
        options = options || {};
        state.step = step;

        sections.forEach(function (section) {
            section.hidden = Number(section.dataset.step) !== step;
        });

        backButton.hidden = step === 1;

        $$('[data-progress-step]').forEach(function (item) {
            const n = Number(item.dataset.progressStep);
            const s = n < step ? 'done' : (n === step ? 'current' : 'todo');
            item.dataset.state = s;
            $('[data-mark]', item).textContent = s === 'done' ? '✓' : String(n);
            if (s === 'current') item.setAttribute('aria-current', 'step'); else item.removeAttribute('aria-current');
        });

        stepLine.textContent = 'Step ' + step + ' of 5 · ' + NAMES[step - 1];

        if (step === 2) markOffBarbers();
        if (step === 3) {
            applyDayAvailability();
            if (date() && !slotsBox.childElementCount) refreshSlots();
        }

        refresh();

        if (!options.quiet) {
            window.scrollTo(0, 0);
            const heading = $('[data-step="' + step + '"] h1', app);
            if (heading) {
                heading.setAttribute('tabindex', '-1');
                heading.focus({ preventScroll: true });
            }
        }
    }

    function next() {
        if (!answered(state.step) || state.submitting) return;

        if (state.step === 4) {
            confirmBooking();
            return;
        }

        go(state.step + 1);
    }

    nextButtons.forEach(function (button) { button.addEventListener('click', next); });
    backButton.addEventListener('click', function () { if (state.step > 1) go(state.step - 1); });

    $$('[data-edit]').forEach(function (button) {
        button.addEventListener('click', function () { go(Number(button.dataset.edit)); });
    });

    /** Everything that depends on the current answers: buttons and summary. */
    function refresh() {
        const ok = answered(state.step);

        nextButtons.forEach(function (button) {
            button.disabled = !ok || state.submitting;
            button.textContent = state.submitting
                ? 'Booking…'
                : (state.step === 4 ? 'Confirm booking' : 'Continue');
        });

        const s = service();
        const b = barber();
        const d = date();
        const t = time();

        const values = {
            1: s ? s.dataset.name + (s.dataset.duration ? ' · ' + s.dataset.duration : '') : '',
            2: b ? b.dataset.name : '',
            3: d && t ? d.dataset.short + ' · ' + t.dataset.label : ''
        };

        $$('[data-summary-row]').forEach(function (row) {
            const step = Number(row.dataset.summaryRow);
            const value = $('[data-summary-value]', row);
            value.textContent = values[step] || 'Not selected';
            value.classList.toggle('text-paper', !!values[step]);
            value.classList.toggle('text-paper-dim', !values[step]);

            const edit = $('[data-edit]', row);
            if (edit) edit.hidden = !values[step] || state.step === step;
        });

        $$('[data-total]').forEach(function (el) {
            el.textContent = s && s.dataset.priceLabel ? s.dataset.priceLabel : '—';
        });

        const bar = $('[data-bar-main]');
        if (bar) {
            bar.textContent = s
                ? s.dataset.name + (s.dataset.priceLabel ? ' · ' + s.dataset.priceLabel : '')
                : 'Nothing selected yet';
        }
    }

    // ---------- 1 · service ----------

    $$('input[name="service"]', app).forEach(function (input) {
        input.addEventListener('change', refresh);
    });

    // ---------- 2 · barber ----------

    const lockRow = $('[data-barber-lock]', app);
    const barberGrid = $('[data-barber-grid]', app);

    /** Arrived from "Book with Omar": shown as chosen, with a way to change it. */
    function lockBarber(name) {
        $('[data-barber-lock-name]', lockRow).textContent = name;
        lockRow.classList.remove('hidden');
        lockRow.classList.add('flex');
        barberGrid.hidden = true;
    }

    $('[data-barber-change]', app).addEventListener('click', function () {
        lockRow.classList.add('hidden');
        lockRow.classList.remove('flex');
        barberGrid.hidden = false;
    });

    /**
     * Mute the barbers who are not in on the chosen date — or today, before
     * a date is chosen. From each date's off-list, which the server built
     * from the barbers' own hours (EmployeeAvailability).
     */
    function offListFor(dateValue) {
        const option = dateValue
            ? $('[data-day-option="' + dateValue + '"]', app)
            : $('[data-day-option]', app);

        try { return option ? JSON.parse(option.dataset.off || '[]') : []; } catch (e) { return []; }
    }

    function markOffBarbers() {
        const d = date();
        const off = offListFor(d ? d.value : null);
        const when = d ? d.dataset.short : 'today';

        $$('[data-barber-option]', app).forEach(function (option) {
            const isOff = off.indexOf(Number(option.dataset.barberOption)) !== -1;
            const sub = $('[data-barber-sub]', option);

            if (isOff) option.setAttribute('data-off-now', ''); else option.removeAttribute('data-off-now');
            sub.textContent = isOff ? 'Off ' + when : sub.dataset.title;
        });
    }

    $$('input[name="barber"]', app).forEach(function (input) {
        input.addEventListener('change', function () {
            // A different barber is a different set of free times: whatever
            // time was picked belonged to the last one.
            clearTime();
            applyDayAvailability();
            hideErrors();
            slotsBox.innerHTML = '';
            refresh();
        });
    });

    // ---------- 3 · date and time ----------

    /**
     * Grey out the days the shop is shut and, when a barber is chosen, the
     * days that barber is not in. A date that has just become unavailable
     * stops being the chosen one.
     */
    function applyDayAvailability() {
        const chosen = barberId();

        $$('[data-day-option]', app).forEach(function (option) {
            const input = $('input', option);
            let off = [];
            try { off = JSON.parse(option.dataset.off || '[]'); } catch (e) { off = []; }

            const shopOpen = input.dataset.shopOpen === '1';
            const barberOff = chosen !== '' && off.indexOf(Number(chosen)) !== -1;

            input.disabled = !shopOpen || barberOff;

            if (input.disabled && input.checked) {
                input.checked = false;
                clearTime();
                slotsBox.innerHTML = '';
                setSlotsHint('Select a date to see open times.');
            }
        });
    }

    $$('input[name="date"]', app).forEach(function (input) {
        input.addEventListener('change', function () {
            clearTime();
            hideErrors();
            refreshSlots();
            refresh();
        });
    });

    function setSlotsHint(message) {
        slotsHint.textContent = message || '';
        slotsHint.hidden = !message;
    }

    function clearTime() {
        const t = time();
        if (t) t.checked = false;
    }

    function hideErrors() {
        takenBox.hidden = true;
        busyBox.hidden = true;
    }

    // The ticket: a slower earlier request must not overwrite a newer answer.
    // (inherited from booking.js)
    let slotsRequest = 0;

    /**
     * Reload the slot list for the current date and barber.
     *
     * Both change what is available, so both trigger this. The current
     * choice survives the reload when it is still bookable — re-picking a
     * time you already chose because you changed your mind about something
     * else is the kind of small insult that loses a booking.
     */
    function refreshSlots(keepError) {
        const d = date();

        if (!d) {
            slotsBox.innerHTML = '';
            setSlotsHint('Select a date to see open times.');
            return;
        }

        const t = time();
        const previous = t ? t.value : '';
        const ticket = ++slotsRequest;

        if (!keepError) hideErrors();
        setSlotsHint('Loading open times…');
        slotsBox.setAttribute('aria-busy', 'true');
        slotsBox.innerHTML = '<div class="grid grid-cols-[repeat(auto-fill,minmax(104px,1fr))] gap-2">'
            + new Array(12).join('<div class="book-skeleton"></div>') + '</div>';

        const params = { date: d.value };
        if (barberId()) params.barber_id = barberId();

        http.get(config.slotsUrl, { params: params })
            .then(function (response) {
                if (ticket !== slotsRequest) return;

                const slots = (response.data && response.data.slots) || [];
                renderSlots(slots, previous);
            })
            .catch(function () {
                if (ticket !== slotsRequest) return;
                slotsBox.innerHTML = '';
                setSlotsHint('Could not load times. Please check your connection and try again.');
            })
            .finally(function () {
                if (ticket === slotsRequest) slotsBox.removeAttribute('aria-busy');
                refresh();
            });
    }

    function hourOf(value) {
        return Number(String(value).split(':')[0]);
    }

    function renderSlots(slots, previous) {
        slotsBox.innerHTML = '';

        if (!slots.length) {
            setSlotsHint('The shop is closed on this date, or every slot has gone.');
            return;
        }

        let openCount = 0;

        const groups = [
            ['Morning', function (h) { return h < 12; }],
            ['Afternoon', function (h) { return h >= 12 && h < 17; }],
            ['Evening', function (h) { return h >= 17; }]
        ];

        groups.forEach(function (group) {
            const inGroup = slots.filter(function (slot) { return group[1](hourOf(slot.value)); });
            if (!inGroup.length) return;

            const block = document.createElement('fieldset');
            block.className = 'mb-8 border-0 p-0';

            const legend = document.createElement('legend');
            legend.className = 'mb-4 text-[12px] font-bold uppercase tracking-[.2em] text-gold';
            legend.textContent = group[0];
            block.appendChild(legend);

            const grid = document.createElement('div');
            grid.className = 'grid grid-cols-[repeat(auto-fill,minmax(104px,1fr))] gap-2';

            inGroup.forEach(function (slot) {
                const label = document.createElement('label');
                label.className = 'block cursor-pointer';

                const input = document.createElement('input');
                input.type = 'radio';
                input.name = 'time';
                input.value = slot.value;
                input.className = 'peer sr-only';
                input.dataset.label = slot.label;
                input.disabled = !!slot.disabled;
                if (slot.disabled) input.setAttribute('aria-label', slot.label + ' — unavailable');

                if (!slot.disabled) {
                    openCount++;
                    if (slot.value === previous) input.checked = true;
                }

                input.addEventListener('change', function () {
                    hideErrors();
                    refresh();
                });

                const face = document.createElement('span');
                face.className = 'book-slot';
                face.innerHTML = '<span class="book-slot-time"></span>';
                face.firstChild.textContent = slot.label;

                /*
                 * "Unavailable", not "Taken". The endpoint says only that a
                 * time is disabled — and with barbers' own hours, as many of
                 * those are a barber who is not in yet as are a chair already
                 * booked. One honest word for both.
                 */
                if (slot.disabled) {
                    const why = document.createElement('span');
                    why.className = 'text-[10px] font-bold uppercase tracking-label';
                    why.textContent = 'Unavailable';
                    face.appendChild(why);
                }

                label.appendChild(input);
                label.appendChild(face);
                grid.appendChild(label);
            });

            block.appendChild(grid);
            slotsBox.appendChild(block);
        });

        if (openCount === 0) {
            if (barberId()) {
                showBusy();
            } else {
                setSlotsHint('Every slot on this date has gone. Please try another day.');
            }
        } else {
            setSlotsHint('');
        }
    }

    /** A named barber with nothing left that day, and the way out of it. */
    function showBusy() {
        const b = barber();
        const d = date();

        $('[data-error-busy-text]', busyBox).innerHTML = '';
        const strong = document.createElement('strong');
        strong.textContent = (b ? b.dataset.name : 'This barber') + ' is fully booked on ' + (d ? d.dataset.long : 'this date') + '.';
        $('[data-error-busy-text]', busyBox).appendChild(strong);
        $('[data-error-busy-text]', busyBox).appendChild(document.createTextNode(' Try another day, or see who else is free.'));

        busyBox.hidden = false;
        setSlotsHint('');
    }

    $('[data-switch-any]', app).addEventListener('click', function () {
        const any = $('input[name="barber"][value=""]', app);
        any.checked = true;
        applyDayAvailability();
        hideErrors();
        refreshSlots();
        refresh();
    });

    // ---------- 4 · your details ----------

    const welcome = $('[data-welcome]', app);

    function setIfEmpty(id, value) {
        const el = document.getElementById(id);
        if (el && !el.value && value) el.value = value;
    }

    function showDetailsError(message, field) {
        $('[data-details-error-text]', detailsError).textContent = message;
        detailsError.hidden = !message;

        $$('#book-details .field').forEach(function (el) { el.removeAttribute('aria-invalid'); });
        if (field) {
            const el = document.getElementById(field);
            if (el) el.setAttribute('aria-invalid', 'true');
        }
    }

    /**
     * Step one of the old modal, without its own screen.
     *
     * The number is sent the moment it is complete, as the modal sent it on
     * Continue: the shop keeps it even if this person goes no further, and a
     * returning customer gets their name filled in. It is sent again with the
     * consent box when they confirm — consent only ever grants on the server,
     * never withdraws, so an unticked box on this early call costs nothing.
     */
    function identify(withConsent) {
        const digits = nationalDigits(phoneInput.value);

        return http.post(config.identifyUrl, {
            // Digits only. The server normalises anyway, but there is no
            // reason to make it undo formatting this end put on.
            phone: digits,
            sms_marketing_consent: withConsent && consentBox.checked ? 1 : 0
        }).then(function (response) {
            const data = response.data || {};

            state.identifiedPhone = digits;
            remember(digits);

            // Prefilled only for a number the shop already knows, and never
            // over what the customer has already typed. Name only: the
            // endpoint does not return an email and must not start.
            if (data.known && data.first_name) {
                setIfEmpty('book-first-name', data.first_name);
                setIfEmpty('book-last-name', data.last_name);
                $('[data-welcome-text]', welcome).textContent = 'Welcome back, ' + data.first_name + '. We filled in your name.';
                welcome.hidden = false;
            }

            refresh();
            return data;
        });
    }

    let identifiedDigits = '';

    phoneInput.addEventListener('input', function () {
        reformatPhone();
        showDetailsError('');

        const digits = nationalDigits(phoneInput.value);

        if (digits.length !== 10) {
            welcome.hidden = true;
        } else if (digits !== identifiedDigits) {
            identifiedDigits = digits;
            // Quietly: a failure here is reported, if it still matters, when
            // they confirm.
            identify(false).catch(function (error) {
                const status = error.response && error.response.status;
                if (status === 422) showDetailsError('Enter a 10-digit US mobile number.', 'book-phone');
            });
        }

        refresh();
    });

    ['book-first-name', 'book-last-name', 'book-email'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function () {
            showDetailsError('');
            refresh();
        });
    });

    $('#book-details').addEventListener('submit', function (event) {
        event.preventDefault();
        next();
    });

    // ---------- conversion reporting (inherited from booking.js) ----------

    /**
     * Tell Google Ads a booking happened, then carry on.
     *
     * Everything here is optional and nothing here may break a booking that
     * has already succeeded. gtag is absent whenever an ad blocker, a privacy
     * setting or a network failure stopped the tag loading — which is a large
     * minority of visitors — and the label is empty until the conversion
     * action exists in Google Ads. In every one of those cases this does
     * nothing, quietly, and `done` runs straight away.
     *
     * New on the page: `done`. The modal stayed on the same page after a
     * booking; the page navigates to the confirmation, and leaving too soon
     * can cancel the beacon. gtag's event_callback says when it has gone, and
     * a timeout makes sure a tag that never answers cannot hold anybody up.
     */
    function reportConversion(done) {
        let finished = false;
        const finish = function () {
            if (finished) return;
            finished = true;
            done();
        };

        try {
            const adsId = app.dataset.adsId;
            const label = app.dataset.adsLabel;

            if (!adsId || !label || typeof window.gtag !== 'function') {
                finish();
                return;
            }

            const payload = { send_to: adsId + '/' + label, currency: 'USD', event_callback: finish };

            const chosen = service();
            const price = chosen && chosen.dataset ? parseFloat(chosen.dataset.price) : NaN;

            // Only when the service actually has a price. A conversion
            // reported as worth nothing is worse than one with no value.
            if (!isNaN(price)) {
                payload.value = price;
            }

            window.gtag('event', 'conversion', payload);
            setTimeout(finish, 1000);
        } catch (e) {
            // A booking is confirmed either way; this is bookkeeping.
            finish();
        }
    }

    // ---------- confirm ----------

    function confirmBooking() {
        const digits = nationalDigits(phoneInput.value);

        /*
         * Ten, exactly. The field asks for a US national number with the
         * country code already supplied, so anything shorter is half-typed.
         * Checked here as well as on the server, so an obvious typo costs a
         * message rather than a round trip.
         */
        if (digits.length !== 10) {
            showDetailsError('Enter a 10-digit US mobile number.', 'book-phone');
            return;
        }

        state.submitting = true;
        showDetailsError('');
        refresh();

        identify(true)
            .then(function () {
                return http.post(config.storeUrl, {
                    first_name: document.getElementById('book-first-name').value,
                    last_name: document.getElementById('book-last-name').value,
                    email: document.getElementById('book-email').value,
                    // The number identify accepted, not whatever is in the box
                    // now: the two requests must reach the same customer.
                    phone: state.identifiedPhone || digits,
                    date: date().value,
                    time: time().value,
                    service_id: serviceId(),
                    barber_id: barberId() || null
                });
            })
            .then(function () {
                // Before anything is reset or left: the chosen service is
                // still selected and its price still readable.
                reportConversion(function () {
                    window.location.assign(config.confirmedUrl);
                });
            })
            .catch(function (error) {
                state.submitting = false;
                handleFailure(error);
                refresh();
            });
    }

    /** Each refusal, sent back to the step that can fix it. */
    function handleFailure(error) {
        const status = error.response && error.response.status;
        const data = (error.response && error.response.data) || {};

        if (status === 429) {
            showDetailsError('Too many tries. Give it a minute and try again.');
            return;
        }

        if (status === 419) {
            showDetailsError('This page has been open a while. Refresh it and your choices will need picking again.');
            return;
        }

        if (status === 422 && data.errors) {
            const field = Object.keys(data.errors)[0];
            const message = data.errors[field][0];
            const stepFor = { service_id: 1, barber_id: 2, date: 3, time: 3 };

            if (stepFor[field]) {
                go(stepFor[field]);
                if (stepFor[field] === 3) {
                    takenBox.hidden = false;
                    $('[data-error-taken-text]', takenBox).textContent = message;
                }
                return;
            }

            showDetailsError(message, 'book-' + field.replace(/_/g, '-'));
            return;
        }

        if (status === 422 && data.message) {
            /*
             * Two different refusals with two different remedies: pick
             * another time, or another barber. Saying "not available" for
             * both leaves the customer guessing. (inherited from booking.js)
             */
            const barberBusy = /barber is already booked/i.test(data.message);
            const t = time();
            const lost = t ? t.dataset.label : 'that time';

            go(3);

            if (barberBusy) {
                // Not "fully booked": the barber may well have other times
                // that day. Say what happened, and both ways forward.
                const text = $('[data-error-busy-text]', busyBox);
                text.innerHTML = '';
                const strong = document.createElement('strong');
                strong.textContent = 'Someone booked ' + (barber() ? barber().dataset.name : 'this barber') + ' at ' + lost + ' a moment ago.';
                text.appendChild(strong);
                text.appendChild(document.createTextNode(' Pick another time below, or see who else is free.'));
                busyBox.hidden = false;
            } else {
                takenBox.hidden = false;
                $('[data-error-taken-text]', takenBox).textContent = 'Someone booked ' + lost + ' a moment ago. Pick another time below.';
            }

            // Either way the picture has changed, so reload it — and keep the
            // message we have just shown.
            clearTime();
            refreshSlots(true);
            return;
        }

        showDetailsError(data.message || 'Something went wrong. Please try again.');
    }

    // ---------- the phone's summary sheet ----------

    const toggle = $('[data-summary-toggle]');
    const sheet = $('[data-summary-sheet]');

    if (toggle && sheet) {
        toggle.addEventListener('click', function () {
            const open = sheet.hidden;
            sheet.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            $('[data-chevron]', toggle).textContent = open ? '▾' : '▴';
        });
    }

    // ---------- start ----------

    // Formatted on the way in: what was stored is digits, what a person
    // should see is their phone number. The consent box is never prefilled.
    phoneInput.value = pretty(remembered());
    consentBox.checked = false;

    if (config.lockedBarberId) {
        const locked = $('input[name="barber"][value="' + config.lockedBarberId + '"]', app);
        if (locked) {
            locked.checked = true;
            lockBarber(config.lockedBarberName || locked.dataset.name);
        }
    }

    // Start at the first question nobody has answered yet: a "Book with
    // Omar" link with a service already chosen lands on the date.
    let first = 1;
    while (first < 4 && answered(first)) first++;

    go(first, { quiet: true });
})();
