// Sign-in pages: show/hide password, and the table lamp that warms up
// as the form is filled in and flickers on when it's sent.

const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

document.querySelectorAll('[data-reveal]').forEach((button) => {
    const input = document.getElementById(button.dataset.reveal);
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', String(show));
        input.focus();
    });
});

document.querySelectorAll('form[data-auth-form]').forEach((form) => {
    const scene = document.querySelector('[data-scene]');
    const required = [...form.querySelectorAll('input[required]')];
    const submit = form.querySelector('[type="submit"]');

    const setLamp = (state) => {
        if (scene) scene.dataset.lamp = state;
    };
    const warmUp = () => setLamp(required.every((input) => input.value.trim()) ? 'warm' : 'off');

    form.addEventListener('input', warmUp);
    warmUp();

    form.addEventListener('submit', (event) => {
        if (form.dataset.sent) {
            event.preventDefault();
            return;
        }
        form.dataset.sent = 'true';
        submit.setAttribute('aria-busy', 'true');
        submit.querySelector('span').textContent = submit.dataset.busy || 'Please wait…';
        form.querySelector('[data-working]')?.removeAttribute('hidden');

        if (!scene || reduceMotion) return;

        // Let the lights come on before the page changes.
        event.preventDefault();
        setLamp('on');
        setTimeout(() => form.submit(), 550);
    });
});
