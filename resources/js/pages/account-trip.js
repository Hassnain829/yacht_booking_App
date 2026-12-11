/**
 * Trip detail.
 *  - "Cancel trip" (PLAN 5.4): the dialog's form posts to the server (account.trips.cancel): the time is freed and
 *    the refund its policy gives waits for the team's approval. The dialog opens again by itself when the server
 *    sends it back with an error.
 *  - "Report a problem" (7.4): sent through lib/http.js with its photos (one idempotency key per report); the
 *    server's field errors are shown on their fields.
 * Everything is checked here for UX only — the server checks it again.
 */
import { http, HttpError, newIdempotencyKey } from '../lib/http.js';
import { html, setHtml } from '../lib/dom.js';
import { toast } from '../lib/toast.js';
import { setFieldError } from '../ui/field-errors.js';

export const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
export const MAX_PHOTO_BYTES = 10 * 1024 * 1024;
export const MAX_TOTAL_BYTES = 25 * 1024 * 1024;
export const MIN_DESCRIPTION = 20;

/**
 * The report form's checks (the server's rules, for quick feedback).
 *
 * @param {{category: string, description: string, files: {type: string, size: number}[], max: number}} report
 * @returns {{category: string, description: string, photos: string}} a message per field ('' = fine)
 */
export function checkReport({ category, description, files, max }) {
    const total = files.reduce((sum, file) => sum + file.size, 0);
    return {
        category: category ? '' : 'Please choose what went wrong.',
        description: description.trim().length >= MIN_DESCRIPTION ? '' : `Please describe what happened (at least ${MIN_DESCRIPTION} characters).`,
        photos: files.length > max
            ? `Up to ${max} photos.`
            : files.some((file) => !PHOTO_TYPES.includes(file.type) || file.size > MAX_PHOTO_BYTES)
              ? 'Photos must be JPG, PNG or WEBP, up to 10 MB each.'
              : total > MAX_TOTAL_BYTES
                ? 'Your photos are too large together (25 MB at most). Please send fewer or smaller ones.'
                : '',
    };
}

export default function accountTrip() {
    reportForm();
    cancelDialog();
}

function reportForm() {
    const form = document.getElementById('report-form');
    if (!form) return;

    const max = Number(form.dataset.maxPhotos) || 5;
    const { category, description } = form.elements;
    const photos = document.getElementById('report-photos');
    const problem = form.querySelector('[data-report-error]');
    const button = form.querySelector('button[type=submit]');
    const fields = { category, description, photos };
    const showProblem = (message) => {
        problem.textContent = message;
        problem.classList.toggle('hidden', !message);
    };
    for (const field of Object.values(fields)) field.addEventListener('change', () => setFieldError(field, ''));
    description.addEventListener('input', () => setFieldError(description, ''));

    const key = newIdempotencyKey(); // one report: a retry after a lost answer is the same report
    let sending = false;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sending) return;
        showProblem('');
        const files = [...photos.files];
        const messages = checkReport({ category: category.value, description: description.value, files, max });
        for (const [name, message] of Object.entries(messages)) setFieldError(fields[name], message);
        const firstBad = Object.keys(messages).find((name) => messages[name]);
        if (firstBad) {
            fields[firstBad].focus();
            return;
        }

        const data = new FormData();
        data.append('category', category.value);
        data.append('description', description.value.trim());
        for (const file of files) data.append('photos[]', file);

        sending = true;
        button.disabled = true;
        try {
            await http.post(form.dataset.action, data, { idempotencyKey: key, timeout: 120000 });
            const box = document.createElement('div');
            box.className = 'mt-5 rounded-2xl bg-emerald-50 p-5 text-sm text-emerald-900 ring-1 ring-emerald-200';
            box.setAttribute('role', 'status');
            setHtml(box, html`<p class="font-bold">Thanks — your report was sent</p><p class="mt-1">Our team replies by email within 1 business day.</p>`);
            form.replaceWith(box);
            toast('Report sent');
        } catch (error) {
            if (error instanceof HttpError && error.isValidation) {
                let shown = false;
                for (const [name, field] of Object.entries(fields)) {
                    const photoError = name === 'photos' ? Object.keys(error.errors).find((errorKey) => errorKey.startsWith('photos.')) : null;
                    const message = error.first(name) || (photoError ? error.first(photoError) : '');
                    setFieldError(field, message);
                    if (message && !shown) {
                        field.focus();
                        shown = true;
                    }
                }
                showProblem(error.first('report') || (shown ? '' : error.message));
            } else {
                showProblem(error instanceof HttpError ? error.message : 'Something went wrong. Please try again.');
            }
        } finally {
            sending = false;
            button.disabled = false;
        }
    });
}

function cancelDialog() {
    const dialog = document.getElementById('cancel-dialog');
    if (!dialog) return;

    const form = document.getElementById('cancel-form');
    const reason = form.elements.reason;
    const open = () => {
        dialog.showModal();
        reason.focus();
    };
    document.querySelector('[data-open-cancel]')?.addEventListener('click', open);
    dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close(); // click on the backdrop
    });
    reason.addEventListener('change', () => setFieldError(reason, ''));

    let sent = false;
    form.addEventListener('submit', (event) => {
        if (!reason.value) {
            event.preventDefault();
            setFieldError(reason, 'Please choose a reason.');
            reason.focus();
            return;
        }
        if (sent) {
            event.preventDefault(); // one cancellation per click
            return;
        }
        sent = true;
        form.querySelector('button[type=submit]').disabled = true;
    });

    if (dialog.hasAttribute('data-open-on-load')) open();
}
