/**
 * Manage a boat → Durations & pricing (PLAN 6.5). "Suggested" fills every package price (and the hourly rate) from
 * our Chicago rate table and locks them; "Custom" gives the owner's own back. Each length shows what the owner
 * would earn (estimate only, the same rule as the wizard: price − commission + fuel & cleaning, plus the owner
 * captain's price). The server checks and saves everything; prices on a live boat wait for the team.
 */
import { dollarsToCents, ownerNetCents } from '../lib/owner-estimate.js';
import { formatCents } from '../lib/money.js';

export default function ownerPricing() {
    const form = document.getElementById('pricing-form');
    if (!form) return;

    const data = JSON.parse(form.dataset.pricing);
    const own = { hourly: '', prices: {} };
    const rows = [...form.querySelectorAll('[data-length]')];
    const hourly = form.querySelector('[data-hourly]');
    const cleaning = form.querySelector('[data-cleaning]');
    const suggested = () => form.querySelector('[data-mode]:checked')?.value === 'suggested';

    const paint = () => {
        const cleaningCents = dollarsToCents(cleaning?.value || '0') ?? 0;
        for (const row of rows) {
            const offered = row.querySelector('[data-duration]').checked;
            row.classList.toggle('opacity-40', !offered);
            const price = dollarsToCents(row.querySelector('[data-price]').value);
            const captain = dollarsToCents(row.querySelector('[data-captain]')?.value || '0') ?? 0;
            row.querySelector('[data-earn]').textContent = offered && price ? formatCents(ownerNetCents(price, cleaningCents, data.commissionBp) + captain, { cents: 'never' }) : '—';
        }
    };

    const applyMode = () => {
        const on = suggested();
        for (const row of rows) {
            const input = row.querySelector('[data-price]');
            const hours = row.dataset.length;
            if (on) {
                if (!input.readOnly) own.prices[hours] = input.value;
                input.value = data.suggested[hours] ?? '';
            } else if (input.readOnly) {
                input.value = own.prices[hours] ?? input.value;
            }
            input.readOnly = on;
        }
        if (hourly) {
            if (on) {
                if (!hourly.readOnly) own.hourly = hourly.value;
                hourly.value = data.suggestedHourly;
            } else if (hourly.readOnly) {
                hourly.value = own.hourly || hourly.value;
            }
            hourly.readOnly = on;
        }
        paint();
    };

    form.addEventListener('change', (event) => {
        if (event.target instanceof Element && event.target.matches('[data-mode]')) applyMode();
        else paint();
    });
    form.addEventListener('input', paint);
    applyMode();
}
