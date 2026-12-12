/**
 * Admin → Payouts (PLAN 7.5): in each "Approve" dialog, the bank transfer reference is shown (and sent) only when
 * "I paid it by bank transfer" is chosen. UX only — the server ignores a reference for a Stripe transfer.
 */
export const METHOD_FIELDS = {
    stripe_connect: [],
    manual: ['manual'],
};

/** @returns {string[]} the fields a payout method takes ('' = none chosen yet) */
export function methodFields(method) {
    return Object.hasOwn(METHOD_FIELDS, method) ? METHOD_FIELDS[method] : [];
}

export default function adminPayouts() {
    for (const form of document.querySelectorAll('[data-payout-method-form]')) {
        const select = form.querySelector('[data-payout-method]');
        if (!select) continue;
        const sync = () => {
            const shown = methodFields(select.value);
            for (const field of form.querySelectorAll('[data-method-field]')) {
                const on = shown.includes(field.dataset.methodField);
                field.hidden = !on;
                for (const input of field.querySelectorAll('input')) input.disabled = !on;
            }
        };
        select.addEventListener('change', sync);
        sync();
    }
}
