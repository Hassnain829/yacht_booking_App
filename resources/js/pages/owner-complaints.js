/**
 * Complaints (PLAN 7.4): the owner's response to a guest's report — sent once through lib/http.js
 * (PATCH /owner/complaints/{ulid}); the saved text replaces the form. Length is checked here for UX only — the
 * server checks it again (plain text, 10–2000 characters).
 */
import { http, HttpError } from '../lib/http.js';
import { html, setHtml } from '../lib/dom.js';
import { toast } from '../lib/toast.js';
import { setFieldError } from '../ui/field-errors.js';

const MIN = 10;
const MAX = 2000;

export default function ownerComplaints() {
    for (const form of document.querySelectorAll('[data-response-form]')) {
        const textarea = form.querySelector('textarea');
        const counter = form.querySelector('[data-count]');
        const button = form.querySelector('button[type=submit]');
        let sending = false;

        textarea.addEventListener('input', () => {
            counter.textContent = String(MAX - textarea.value.length);
            setFieldError(textarea, '');
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (sending) return;
            const text = textarea.value.trim();
            if (text.length < MIN) {
                setFieldError(textarea, `Please write at least ${MIN} characters.`);
                textarea.focus();
                return;
            }

            sending = true;
            button.disabled = true;
            try {
                const { data } = await http.patch(form.dataset.action, { response: text.slice(0, MAX) });
                const box = document.createElement('div');
                box.className = 'rounded-2xl border border-navy-100 p-5';
                setHtml(box, html`
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-navy-400">Your response</p>
                    <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-navy-700">${data.response}</p>
                    <p class="mt-3 text-xs font-semibold text-emerald-700">Sent to our team · just now</p>`);
                form.replaceWith(box);
                const status = box.closest('article')?.querySelector('[data-complaint-status]');
                if (status) {
                    status.textContent = 'Under review';
                    status.className = 'rounded-full bg-navy-100 px-2.5 py-1 text-[11px] font-extrabold uppercase tracking-wider text-navy-700';
                }
                toast('Response sent to our team');
            } catch (error) {
                const message = error instanceof HttpError ? error.first('response') || error.message : 'Something went wrong. Please try again.';
                setFieldError(textarea, message);
                textarea.focus();
            } finally {
                sending = false;
                button.disabled = false;
            }
        });
    }
}
