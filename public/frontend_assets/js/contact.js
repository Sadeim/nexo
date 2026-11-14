/*
 * The contact page's message form.
 *
 * Posts the same four fields to the same endpoint the old page did
 * (contact.submit), which answers {success, message} — 400 with the first
 * validation message when something is missing. Without JavaScript the form
 * still posts normally.
 */
(function () {
    'use strict';

    var form = document.getElementById('contact-form');
    if (!form) return;

    var result = form.querySelector('[data-contact-result]');
    var button = form.querySelector('button[type="submit"]');
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function say(message, ok) {
        result.textContent = message;
        result.classList.remove('hidden');
        result.classList.toggle('text-ok', !!ok);
        result.classList.toggle('text-danger', !ok);
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        var body = {};
        ['name', 'email', 'subject', 'message'].forEach(function (field) {
            body[field] = (form.elements[field] && form.elements[field].value) || '';
        });

        var label = button.textContent;
        button.disabled = true;
        button.textContent = 'Sending…';

        fetch(form.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify(body)
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    return { ok: res.ok, data: data };
                });
            })
            .then(function (reply) {
                if (reply.ok && reply.data.success) {
                    form.reset();
                    say('Thanks — your message is with the shop.', true);
                } else {
                    say(reply.data.message || 'Something went wrong. Please try again.', false);
                }
            })
            .catch(function () {
                say('Could not reach the shop. Please check your connection and try again.', false);
            })
            .finally(function () {
                button.disabled = false;
                button.textContent = label;
            });
    });
})();
