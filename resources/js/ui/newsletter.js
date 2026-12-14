import { toast } from '../lib/toast.js';
import { http, HttpError } from '../lib/http.js';

/**
 * Footer newsletter form (PLAN 9.2): POST /newsletter (rate-limited, honeypot, Turnstile when on). The server
 * answers the same for every address — double opt-in: the confirmation link in the email finishes it.
 */
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

export function initNewsletter(root = document) {
    root.querySelectorAll('form[data-newsletter]').forEach((form) => {
        let sending = false;
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (sending) return;
            const input = form.querySelector('input[type="email"]');
            const email = input?.value.trim() ?? '';
            if (!EMAIL.test(email) || email.length > 254) {
                toast('Please enter a valid email address.', 'error');
                input?.focus();
                return;
            }
            sending = true;
            try {
                await http.post(form.dataset.newsletter, {
                    email,
                    website: form.elements.website?.value ?? '',
                    // The widget sits under the pill-shaped form, so its field is the form's sibling.
                    'cf-turnstile-response': form.parentElement?.querySelector('[name="cf-turnstile-response"]')?.value ?? null,
                });
                form.reset();
                toast('Almost done! Check your inbox and confirm your subscription.');
            } catch (error) {
                toast(error instanceof HttpError ? (Object.values(error.errors)[0]?.[0] ?? error.message) : 'Something went wrong. Please try again.', 'error');
            } finally {
                sending = false;
                const widget = form.parentElement?.querySelector('.cf-turnstile');
                if (widget) window.turnstile?.reset?.(widget);
            }
        });
    });
}
