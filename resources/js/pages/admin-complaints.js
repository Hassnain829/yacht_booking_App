/**
 * Admin → Complaints (PLAN 7.4): in each "Resolve" dialog, only the amount fields the chosen outcome takes are
 * shown (a deduction, a refund, both, or none). UX only — the server ignores an amount the outcome doesn't take.
 */
export const OUTCOME_FIELDS = {
    no_action: [],
    deduction: ['deduction'],
    refund: ['refund'],
    deduction_and_refund: ['deduction', 'refund'],
    reject: [],
};

/** @returns {string[]} the amount fields an outcome takes ('' = none chosen yet) */
export function fieldsFor(outcome) {
    return Object.hasOwn(OUTCOME_FIELDS, outcome) ? OUTCOME_FIELDS[outcome] : [];
}

export default function adminComplaints() {
    for (const form of document.querySelectorAll('[data-resolve-form]')) {
        const select = form.querySelector('[data-outcome]');
        if (!select) continue;
        const sync = () => {
            const shown = fieldsFor(select.value);
            for (const field of form.querySelectorAll('[data-outcome-field]')) {
                const on = shown.includes(field.dataset.outcomeField);
                field.hidden = !on;
                for (const input of field.querySelectorAll('input')) input.disabled = !on;
            }
        };
        select.addEventListener('change', sync);
        sync();
    }
}
