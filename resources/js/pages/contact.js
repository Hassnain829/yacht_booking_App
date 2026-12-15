import { toast } from '../lib/toast.js';
import { http, HttpError } from '../lib/http.js';
import { setFieldError } from '../ui/field-errors.js';

/**
 * Contact form (PLAN 9.1): friendly checks first (the server validates again), then POST /contact — stored, the
 * business emailed and the sender sent an auto-reply. The server's 422 errors go next to their fields; a bot (the
 * honeypot) hears the same "sent" answer from the server. Turnstile's field is sent when the widget is on. Since 10.A the
 * group size and experience are radio pills and the date is the site's calendar (a hidden YYYY-MM-DD input).
 */
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
const MESSAGES = {
    name: 'Please enter your name',
    email: 'Please enter a valid email',
    message: 'Please add a short message',
};

function check(field) {
    const value = field.value.trim();
    const bad = field.required && (!value || (field.type === 'email' && !EMAIL.test(value)));
    setFieldError(field, bad ? MESSAGES[field.name] : '');
    return !bad;
}

export default function contact() {
    const form = document.getElementById('contact-form');
    const success = document.getElementById('contact-success');
    if (!form || !success) return;

    const required = () => ['name', 'email', 'message'].map((name) => form.elements[name]);

    form.addEventListener(
        'blur',
        (event) => {
            if (event.target instanceof HTMLElement && event.target.required) check(event.target);
        },
        true,
    );

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const results = required().map(check);
        if (!results.every(Boolean)) {
            toast('Please fix the highlighted fields', 'error');
            required()[results.indexOf(false)].focus();
            return;
        }
        send(form, success);
    });

    document.getElementById('cs-again')?.addEventListener('click', () => {
        success.classList.add('hidden');
        form.classList.remove('hidden');
        form.elements.name.focus();
    });
}

async function send(form, success) {
    const button = form.querySelector('button[type="submit"]');
    const label = button.querySelector('.btn-label');
    if (button.disabled) return;
    button.disabled = true;
    label.textContent = 'Sending…';
    const F = form.elements;
    try {
        await http.post(form.action, {
            name: F.name.value.trim(),
            email: F.email.value.trim(),
            phone: F.phone.value.trim() || null,
            date: F.date.value || null,
            guests: F.guests?.value || null, // radio pills: the checked one's value
            experience: F.experience?.value || null,
            message: F.message.value.trim(),
            website: F.website.value,
            'cf-turnstile-response': F['cf-turnstile-response']?.value ?? null,
        });
        document.getElementById('cs-name').textContent = F.name.value.trim().split(/\s+/)[0];
        form.classList.add('hidden');
        success.classList.remove('hidden');
        success.focus();
        form.reset();
        // The calendar's input is hidden, and reset() keeps a hidden input's value: clear it, then repaint the picker.
        F.date.value = '';
        F.date.dispatchEvent(new Event('change'));
    } catch (error) {
        let shown = false;
        if (error instanceof HttpError && error.isValidation) {
            for (const [name, messages] of Object.entries(error.errors)) {
                if (F[name] instanceof HTMLElement) {
                    setFieldError(F[name], messages[0]);
                    shown = true;
                }
            }
        }
        toast(shown ? 'Please fix the highlighted fields' : error instanceof HttpError ? (Object.values(error.errors)[0]?.[0] ?? error.message) : 'Something went wrong. Please try again.', 'error');
    } finally {
        button.disabled = false;
        label.textContent = 'Send message';
        const widget = form.querySelector('.cf-turnstile');
        if (widget) window.turnstile?.reset?.(widget);
    }
}
