<div id="contact-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="contact-title">
    <div class="max-h-full w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
        <div class="mb-4 flex items-center justify-between">
            <h2 id="contact-title" class="text-xl font-bold">Contact us</h2>
            <button type="button" id="close-contact-modal" class="text-2xl leading-none opacity-60 hover:opacity-100" aria-label="Close">&times;</button>
        </div>

        <p id="contact-success" class="hidden rounded-lg bg-green-50 p-4 text-green-800"></p>

        <form id="contact-form" class="space-y-4" novalidate>
            <div>
                <label for="contact-name" class="mb-1 block text-sm font-medium">Name</label>
                <input id="contact-name" name="name" type="text" required maxlength="255" class="w-full rounded-lg border border-black/20 px-3 py-2">
                <p class="mt-1 text-sm text-red-600" data-error="name"></p>
            </div>
            <div>
                <label for="contact-email" class="mb-1 block text-sm font-medium">Email</label>
                <input id="contact-email" name="email" type="email" required maxlength="255" class="w-full rounded-lg border border-black/20 px-3 py-2">
                <p class="mt-1 text-sm text-red-600" data-error="email"></p>
            </div>
            <div>
                <label for="contact-subject" class="mb-1 block text-sm font-medium">Subject</label>
                <input id="contact-subject" name="subject" type="text" required maxlength="255" class="w-full rounded-lg border border-black/20 px-3 py-2">
                <p class="mt-1 text-sm text-red-600" data-error="subject"></p>
            </div>
            <div>
                <label for="contact-message" class="mb-1 block text-sm font-medium">Message</label>
                <textarea id="contact-message" name="message" rows="5" required maxlength="5000" class="w-full rounded-lg border border-black/20 px-3 py-2"></textarea>
                <p class="mt-1 text-sm text-red-600" data-error="message"></p>
            </div>
            @if (config('services.recaptcha.enabled'))
                <div>
                    <div id="contact-recaptcha"></div>
                    <p class="mt-1 text-sm text-red-600" data-error="recaptcha_token"></p>
                </div>
            @endif
            <p class="text-sm text-red-600" data-error="form"></p>
            <button type="submit" id="contact-submit" class="rounded-lg px-5 py-2 font-semibold text-white disabled:opacity-60" style="background:#FF5155">Send message</button>
        </form>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('contact-modal');
    const form = document.getElementById('contact-form');
    const success = document.getElementById('contact-success');
    const submit = document.getElementById('contact-submit');
    const recaptchaEnabled = @json(config('services.recaptcha.enabled'));
    const siteKey = @json(config('services.recaptcha.site_key'));
    let widgetId = null;

    if (recaptchaEnabled) {
        window.onContactRecaptchaLoad = function () {
            widgetId = grecaptcha.render('contact-recaptcha', { sitekey: siteKey });
        };
    }

    function open() {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function close() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function clearErrors() {
        form.querySelectorAll('[data-error]').forEach((el) => { el.textContent = ''; });
    }

    document.getElementById('open-contact-modal').addEventListener('click', function (event) {
        event.preventDefault();
        open();
    });
    document.getElementById('close-contact-modal').addEventListener('click', close);
    modal.addEventListener('click', (event) => { if (event.target === modal) { close(); } });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') { close(); } });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        clearErrors();
        submit.disabled = true;

        const data = Object.fromEntries(new FormData(form));
        if (recaptchaEnabled) {
            data.recaptcha_token = widgetId !== null ? grecaptcha.getResponse(widgetId) : '';
        }

        try {
            const response = await fetch(@json(route('contact.store')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': @json(csrf_token()),
                },
                body: JSON.stringify(data),
            });
            const json = await response.json().catch(() => ({}));

            if (response.ok) {
                form.reset();
                form.classList.add('hidden');
                success.textContent = json.message;
                success.classList.remove('hidden');
                return;
            }

            if (response.status === 422 && json.errors) {
                Object.entries(json.errors).forEach(([field, messages]) => {
                    const el = form.querySelector('[data-error="' + field + '"]');
                    if (el) { el.textContent = messages[0]; }
                });
            } else {
                form.querySelector('[data-error="form"]').textContent = 'Something went wrong. Please try again later.';
            }
            if (widgetId !== null) { grecaptcha.reset(widgetId); }
        } catch (e) {
            form.querySelector('[data-error="form"]').textContent = 'Something went wrong. Please try again later.';
        } finally {
            submit.disabled = false;
        }
    });
})();
</script>
@if (config('services.recaptcha.enabled'))
    <script src="https://www.google.com/recaptcha/api.js?onload=onContactRecaptchaLoad&render=explicit" async defer></script>
@endif
