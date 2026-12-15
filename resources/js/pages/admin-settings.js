import { formatCents } from '../lib/money.js';
import { addLeaveGuard } from '../ui/admin.js';

/**
 * Admin → Settings (10.B.2). Each setting is a row showing its value with a Change button (the user, 2026-12-15: not a
 * wall of boxes): Change opens the row's box, Done closes it and shows the new value; a changed row is marked
 * (brass line, "Not saved yet") and Undo puts its saved value back. Under every number a live example says what it
 * means ("On a $1,000 charter, the owner earns $800 and we keep $200"). Unsaved changes are counted (and dotted on
 * their tab), and leaving with any asks first. The open tab is kept in the address and in the form (after saving
 * the page opens on it). Display only: the server checks and saves everything.
 */
const whole = (cents) => formatCents(Math.round(cents), { cents: 'never' });
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
const duration = (hours) => (hours >= 24 && hours % 24 === 0 ? plural(hours / 24, 'day') : plural(hours, 'hour'));
const minutes = (n) => plural(n, 'minute');
const shift = (date, hours = 0, mins = 0) => new Date(date.getTime() + (hours * 60 + mins) * 60000);
const day = (date) => date.toLocaleString('en-US', { weekday: 'long', hour: 'numeric', ...(date.getMinutes() ? { minute: '2-digit' } : {}) });
const clock = (date) => date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });

// Fixed sample times for the examples (any week will do).
const SATURDAY_6PM = new Date(2027, 5, 12, 18, 0);
const MONDAY_10AM = new Date(2027, 5, 7, 10, 0);
const AT_3PM = new Date(2027, 5, 12, 15, 0);

const EXAMPLES = {
    tax_rate: (v) => `On a $1,000 trip, the guest pays ${whole((100000 * v) / 100)} in tax.`,
    weekend_markup: (v) => (v === 0 ? 'Weekends cost the same as weekdays.' : `A boat at $400 an hour costs ${whole(40000 * (1 + v / 100))} an hour from Friday to Sunday.`),
    hold_minutes: (v) => `A guest who starts paying has ${minutes(v)} to finish; after that the time is free for others again.`,
    commission: (v) => `On a $1,000 charter, the owner earns ${whole(100000 - (100000 * v) / 100)} and we keep ${whole((100000 * v) / 100)}.`,
    payout_delay_hours: (v) => (v === 0 ? 'Owners can withdraw a trip\'s earnings as soon as it ends.' : `A trip that ends on Saturday at 6 PM can be withdrawn from ${day(shift(SATURDAY_6PM, v))}.`),
    complaint_window_hours: (v) => (v === 0 ? 'Guests can\'t report a problem after a trip.' : `After a trip that ends on Saturday at 6 PM, guests can report a problem until ${day(shift(SATURDAY_6PM, v))}.`),
    min_withdrawal: (v) => (v === 0 ? 'Owners can ask to be paid any amount.' : `Owners can ask to be paid once they have ${whole(v * 100)} or more available.`),
    captain_offer_hours: (v) => `An offer sent on Monday at 10 AM stays open until ${day(shift(MONDAY_10AM, v))}.`,
    captain_release_hours: (v) => (v === 0 ? 'Captains can give a trip back right up to its start.' : `For a trip on Saturday at 6 PM, the captain can give it back until ${day(shift(SATURDAY_6PM, -v))}.`),
    captain_ack_reminder_hours: (v) => `If a captain hasn't confirmed a trip ${duration(v)} after you assign it, we remind them.`,
    captain_turnaround_minutes: (v) => `A captain whose trip ends at 3:00 PM can start another one at ${clock(shift(AT_3PM, 0, v))}.`,
    extension_cutoff_minutes: (v) => `For a trip that ends at 6:00 PM, guests can ask for more time until ${clock(shift(SATURDAY_6PM, 0, -v))}.`,
    extension_hold_minutes: (v) => `The extra time is kept for ${minutes(v)} while the guest pays.`,
    extension_max_trip_hours: (v) => (v <= 3 ? `A 3-hour trip can't be extended (the longest trip is ${plural(v, 'hour')}).` : `A 3-hour trip can be extended by up to ${plural(v - 3, 'hour')}, ${plural(v, 'hour')} in all.`),
};

/** A number as the row shows it (the same as the server's first view). */
function shown(input) {
    const raw = input.value.trim();
    if (raw === '') return '—';
    const v = Number(raw);
    switch (input.dataset.unit) {
        case '%':
            return `${raw}%`;
        case 'USD':
            return `$${raw}`;
        case 'min':
            return `${raw} min`;
        case 'hours':
            return `${raw} ${v === 1 ? 'hour' : 'hours'}${v >= 48 && v % 24 === 0 ? ` · ${v / 24} days` : ''}`;
        default:
            return raw;
    }
}

const controlsOf = (root) => [...root.querySelectorAll('input, select, textarea')].filter((el) => el.name && !['_token', '_method', 'tab', 'reason', 'password'].includes(el.name));

const isChanged = (el) => {
    if (el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio')) return el.checked !== el.defaultChecked;
    if (el instanceof HTMLSelectElement) return [...el.options].some((option) => option.selected !== option.defaultSelected);
    return el.value !== el.defaultValue;
};

const restore = (el) => {
    if (el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio')) el.checked = el.defaultChecked;
    else if (el instanceof HTMLSelectElement) [...el.options].forEach((option) => (option.selected = option.defaultSelected));
    else el.value = el.defaultValue;
};

export default function adminSettings() {
    const form = document.getElementById('settings-form');
    if (!(form instanceof HTMLFormElement)) return;

    /* Live examples and values */
    const paintNumber = (input) => {
        const out = form.querySelector(`[data-example-for="${CSS.escape(input.dataset.setting)}"]`);
        const make = EXAMPLES[input.dataset.setting];
        const value = input.value.trim() === '' ? NaN : Number(input.value);
        const min = Number(input.min);
        const max = Number(input.max);
        const ok = Number.isFinite(value) && value >= min && value <= max;
        if (out && make) out.textContent = ok ? `Example: ${make(value)}` : `Enter a number from ${min} to ${max}.`;
        const view = input.closest('[data-setting-row]')?.querySelector('[data-view]');
        if (view) view.textContent = shown(input);
    };
    const paintText = (input) => {
        const view = input.closest('[data-setting-row]')?.querySelector('[data-view]');
        if (view) view.textContent = input.value.trim() === '' ? 'Not set' : input.value.trim();
    };
    const gratuityOut = form.querySelector('[data-example-for="gratuity"]');
    const gratuityView = form.querySelector('[data-gratuity-view]');
    const paintGratuity = () => {
        const ticked = [...form.querySelectorAll('[data-gratuity-option]')].filter((box) => box.checked).map((box) => Number(box.value)).sort((a, b) => a - b);
        const chosen = Number(form.elements.default_gratuity?.value);
        const name = (pct) => (pct === 0 ? 'No tip' : `${pct}%`);
        if (gratuityView) gratuityView.textContent = ticked.length ? ticked.map(name).join(' · ') : 'None ticked';
        if (!gratuityOut) return;
        if (ticked.length === 0) gratuityOut.textContent = 'Tick at least one tip option.';
        else if (!ticked.includes(chosen)) gratuityOut.textContent = `The tip picked for guests (${name(chosen)}) must be one of the ticked options — pick another.`;
        else gratuityOut.textContent = `Example: guests see ${ticked.map(name).join(' · ')}, with ${name(chosen)} picked for them.`;
    };
    const paintAll = () => {
        form.querySelectorAll('input[data-setting]').forEach(paintNumber);
        form.querySelectorAll('input[data-text-setting]').forEach(paintText);
        paintGratuity();
    };
    paintAll();

    /* Unsaved changes */
    const counter = form.querySelector('[data-unsaved]');
    let unsaved = 0;
    let saving = false;
    const refresh = () => {
        const changed = controlsOf(form).filter(isChanged);
        unsaved = new Set(changed.map((el) => el.name)).size; // the tip boxes count as one setting
        if (counter) counter.textContent = unsaved === 0 ? 'No changes yet.' : `${plural(unsaved, 'unsaved change')} — saved when you press Save settings.`;
        form.querySelectorAll('[data-setting-row]').forEach((row) => row.classList.toggle('is-changed', controlsOf(row).some(isChanged)));
        for (const tab of document.querySelectorAll('[role="tab"][data-tab-key]')) {
            const panel = document.getElementById(tab.getAttribute('aria-controls'));
            const dot = tab.querySelector('[data-changed-dot]');
            if (panel && dot) dot.hidden = !changed.some((el) => panel.contains(el));
        }
    };

    /* Rows: Change / Done / Undo */
    const setOpen = (row, open) => {
        row.classList.toggle('is-editing', open);
        const label = row.querySelector('[data-edit-label]');
        if (label) label.textContent = open ? 'Done' : 'Change';
        row.querySelector('[data-edit]')?.setAttribute('aria-expanded', String(open));
        if (open) row.querySelector('[data-editor] input, [data-editor] select')?.focus();
    };
    form.querySelectorAll('[data-setting-row]').forEach((row) => row.querySelector('[data-edit]')?.setAttribute('aria-expanded', String(row.classList.contains('is-editing'))));
    form.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const row = target?.closest('[data-setting-row]');
        if (!row) return;
        if (target.closest('[data-edit]')) {
            setOpen(row, !row.classList.contains('is-editing'));
        } else if (target.closest('[data-undo]')) {
            controlsOf(row).forEach(restore);
            paintAll();
            refresh();
            setOpen(row, false);
        }
    });
    // Enter in a box closes the row instead of sending the whole form (the reason and password are asked at the bottom).
    form.addEventListener('keydown', (event) => {
        const row = event.target instanceof Element ? event.target.closest('[data-setting-row]') : null;
        if (row && event.key === 'Enter' && event.target instanceof HTMLInputElement && event.target.type !== 'checkbox') {
            event.preventDefault();
            setOpen(row, false);
            row.querySelector('[data-edit]')?.focus();
        }
    });

    const onEdit = (event) => {
        const el = event.target;
        if (el instanceof HTMLInputElement && el.dataset.setting) paintNumber(el);
        if (el instanceof HTMLInputElement && el.hasAttribute('data-text-setting')) paintText(el);
        if (el instanceof Element && el.closest('[data-gratuity-row]')) paintGratuity();
        refresh();
    };
    form.addEventListener('input', onEdit);
    form.addEventListener('change', onEdit);
    form.addEventListener('submit', () => {
        saving = true;
    });
    addLeaveGuard(() => form.isConnected && unsaved > 0 && !saving); // another admin page (Turbo) asks too
    window.addEventListener('beforeunload', (event) => {
        if (unsaved === 0 || saving || !form.isConnected) return; // a form from an earlier page (Turbo) is gone
        event.preventDefault(); // "Leave site? Changes you made may not be saved."
        event.returnValue = '';
    });
    refresh();

    /* The open tab: in the form (to come back to it after saving) and in the address (for a reload) */
    const tabField = form.querySelector('[data-settings-tab]');
    form.querySelector('[data-tabs]')?.addEventListener('tabs:change', (event) => {
        const key = event.detail?.tab?.dataset.tabKey;
        if (!key || !tabField) return;
        tabField.value = key;
        const url = new URL(window.location.href);
        if (key === 'booking') url.searchParams.delete('tab');
        else url.searchParams.set('tab', key);
        history.replaceState(history.state, '', url); // keep Turbo's history entry
    });
}
