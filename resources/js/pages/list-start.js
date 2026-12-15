/**
 * List your boat — start page (PLAN 6.1). Keeps the earnings estimate live as the length and year change (the same
 * rule as App\Support\Listing\EarningsEstimate, display only) and shows "Enter the make" when the make is "Other".
 * The form itself posts normally; the server validates everything.
 *
 * Guests (user, 2026-11-29): "Continue" reloads the page with the answers (the server keeps them for after login),
 * and the log in / create account dialog opens by itself. Continuing again with the same answers, or the "log in or
 * create a free account" link, just opens the dialog.
 */
import { estimateMonthlyCents } from '../lib/owner-estimate.js';
import { formatCents } from '../lib/money.js';

export default function listStart() {
    const form = document.getElementById('start-form');
    if (!form) return;

    const data = JSON.parse(form.dataset.start);
    const estimate = document.querySelector('[data-estimate]');
    const note = document.querySelector('[data-estimate-note]');
    const header = document.getElementById('earnings');
    const make = form.querySelector('[data-make]');
    const makeOther = form.querySelector('[data-make-other]');

    const paint = () => {
        const cents = estimateMonthlyCents(form.elements.length_ft.value, form.elements.year.value, data.estimate, data.commissionBp, data.year);
        const text = cents ? formatCents(cents, { cents: 'never' }) : '—';
        if (estimate) estimate.textContent = text;
        if (header) header.textContent = text;
        if (note) {
            note.textContent = cents
                ? 'A rough guide for a boat this size in Chicago in season, after our commission. Your own price and calendar decide the rest.'
                : "Add your boat's length to see a rough estimate.";
        }
    };

    form.addEventListener('input', (event) => {
        if (event.target instanceof Element && event.target.matches('[data-estimate-input]')) paint();
    });

    // 10.A: the form is `novalidate` (the harbor / year / make selects are hidden behind the site's dropdowns, where the
    // browser's own bubble can't point): required answers are checked here first; the server validates everything again.
    const problem = (el) => {
        if (!el.required || el.disabled || el.closest('.hidden')) return '';
        if (!String(el.value).trim()) return el instanceof HTMLSelectElement ? 'Please choose one' : 'Please fill this in';
        if (el instanceof HTMLInputElement && !el.checkValidity()) return el.name === 'length_ft' ? 'Enter a length between 8 and 400 ft' : 'Please check this';
        return '';
    };
    const mark = (el, message) => {
        const box = el.closest('[data-field]') ?? el;
        box.classList.toggle('border-red-400', Boolean(message));
        box.classList.toggle('border-navy-200', !message);
        const id = `${el.name}-check`;
        let note = document.getElementById(id);
        if (!message) {
            note?.remove();
            return;
        }
        if (!note) {
            note = document.createElement('span');
            note.id = id;
            note.className = 'mt-1.5 block text-xs font-semibold text-red-600';
            box.after(note);
        }
        note.textContent = message;
    };
    form.addEventListener('submit', (event) => {
        const fields = [...form.elements].filter((el) => el.name && (el instanceof HTMLInputElement || el instanceof HTMLSelectElement));
        const bad = fields.filter((el) => {
            const message = problem(el);
            mark(el, message);
            return message !== '';
        });
        if (bad.length) {
            event.preventDefault();
            event.stopImmediatePropagation(); // nor open the log in dialog
            const first = bad[0];
            (first.closest('[data-field]')?.querySelector('button') ?? first).focus();
        }
    });
    const clear = (event) => {
        if (event.target instanceof HTMLInputElement || event.target instanceof HTMLSelectElement) {
            if (!problem(event.target)) mark(event.target, '');
        }
    };
    form.addEventListener('change', clear);
    form.addEventListener('input', clear);
    const dialog = document.getElementById('auth-dialog');
    if (dialog) {
        const open = () => {
            if (dialog.open) return;
            dialog.showModal();
            if (window.matchMedia('(pointer: fine)').matches) {
                dialog.querySelector('[role=tabpanel]:not([hidden]) input:not([type=hidden])')?.focus(); // no keyboard pop-up on phones
            }
        };
        dialog.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close(); // click on the backdrop
        });
        for (const button of document.querySelectorAll('[data-open-auth]')) button.addEventListener('click', open);
        form.addEventListener('submit', (event) => {
            const kept = new URLSearchParams(window.location.search);
            const same = kept.has('model') && ['harbor', 'year', 'length_ft', 'make', 'make_other', 'model'].every((key) => (kept.get(key) ?? '') === (form.elements[key]?.value ?? ''));
            if (same) {
                event.preventDefault(); // these answers are already kept: no reload needed
                open();
            }
        });
        if (dialog.hasAttribute('data-open-on-load')) open();
    }

    form.addEventListener('change', (event) => {
        if (event.target instanceof Element && event.target.matches('[data-estimate-input]')) paint();
        if (event.target === make) {
            const other = make.value === 'Other';
            makeOther.classList.toggle('hidden', !other);
            makeOther.querySelector('input').required = other;
        }
    });
}
