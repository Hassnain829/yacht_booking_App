/**
 * Owner earnings ESTIMATE for the wizard's Pricing step (display only — the server calculates the real
 * amounts). Same rules as App\Support\Demo\DemoOwner::charterCents() and PLAN §7.5:
 *
 *   weekend rate = hourly × (1 + markup), rounded to whole dollars (Fri–Sun)
 *   charter      = fixed price for that duration, else rate × hours
 *   you earn     = charter − commission (on the charter only) + fuel & cleaning fee
 */

/** "380" / "380.5" / "1,250.00" → cents, or null when it isn't a valid amount. */
export function dollarsToCents(value) {
    const text = String(value ?? '').trim().replace(/,/g, '');
    if (!/^\d{1,7}(\.\d{1,2})?$/.test(text)) return null;
    const [whole, fraction = ''] = text.split('.');
    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
}

export function weekendRateCents(hourlyCents, markupBp) {
    return Math.round((hourlyCents * (10000 + markupBp)) / 10000 / 100) * 100;
}

/**
 * @param {{ hourlyCents: number, markupBp: number, fixedCents?: Record<string, number> }} pricing
 */
export function charterCents({ hourlyCents, markupBp, fixedCents = {} }, hours, weekend) {
    const fixed = fixedCents[String(hours)];
    if (Number.isInteger(fixed) && fixed > 0) return fixed;
    return (weekend ? weekendRateCents(hourlyCents, markupBp) : hourlyCents) * hours;
}

export function ownerNetCents(charter, cleaningCents, commissionBp) {
    return charter - Math.round((charter * commissionBp) / 10000) + cleaningCents;
}

/**
 * The rough monthly earnings on the listing start page and in the wizard header (PLAN 6.1, rule-based). Same rule
 * as App\Support\Listing\EarningsEstimate: the typical hourly price for the boat's length × the booked hours per
 * month, +bonus for a boat built in the last `newer_boat_years`, less the commission — in whole dollars.
 *
 * @param {number} lengthFt
 * @param {number|null} year
 * @param {{ hourly_by_length: {max_ft: number, hourly_cents: number}[], booked_hours_per_month: number, newer_boat_years: number, newer_boat_bonus_bp: number }} table
 * @param {number} commissionBp
 * @param {number} [currentYear]
 * @returns {number|null} cents
 */
export function estimateMonthlyCents(lengthFt, year, table, commissionBp, currentYear = new Date().getFullYear()) {
    const length = Number(lengthFt);
    if (!Number.isFinite(length) || length < 1) return null;
    const rows = table.hourly_by_length;
    const hourly = (rows.find((row) => length <= row.max_ft) ?? rows[rows.length - 1]).hourly_cents;
    let gross = hourly * table.booked_hours_per_month;
    if (year && Number(year) >= currentYear - table.newer_boat_years) {
        gross = Math.round((gross * (10000 + table.newer_boat_bonus_bp)) / 10000);
    }
    return Math.round((gross * (10000 - commissionBp)) / 10000 / 100) * 100;
}
