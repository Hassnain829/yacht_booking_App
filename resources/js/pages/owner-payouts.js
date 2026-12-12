/**
 * Payouts.
 *
 * The payout account (7.1, Stripe Connect Express): "Connect payouts" / "Continue setup" / "Manage on Stripe" ask
 * for the password when the server says it is due (the dialog), POST through lib/http.js and go to the one-time
 * Stripe link the server answers with — only ever stripe.com or our own site. Back from Stripe's form
 * (?connect=return / refresh) the page asks the server to check with Stripe, then reloads without the query.
 *
 * Withdrawals (7.5): the amount is checked here for the owner's sake (the server checks everything again), then
 * the dialog asks for the password (when the server says it is due) and a fresh two-factor code, and POSTs
 * /owner/payouts through lib/http.js with one idempotency key per withdrawal (a retry of the same one never asks
 * twice). The answer is rendered with the escaping `html` template; one withdrawal at a time.
 */
import { http, HttpError, newIdempotencyKey } from '../lib/http.js';
import { html, setHtml } from '../lib/dom.js';
import { toast } from '../lib/toast.js';
import { formatCents } from '../lib/money.js';
import { dollarsToCents } from '../lib/owner-estimate.js';
import { setFieldError } from '../ui/field-errors.js';

/** Where a Stripe link may take the owner: Stripe itself, or back to our site (the test gateway). */
export function isSafePayoutUrl(href, origin = window.location.origin) {
    if (typeof href !== 'string' || href === '') return false;
    let url;
    try {
        url = new URL(href, origin);
    } catch {
        return false;
    }
    if (url.origin === origin) return true;
    return url.protocol === 'https:' && (url.hostname === 'stripe.com' || url.hostname.endsWith('.stripe.com'));
}

function payoutAccount() {
    const card = document.getElementById('payout-method');
    if (!card?.dataset.payouts) return;

    const cfg = JSON.parse(card.dataset.payouts);
    const error = card.querySelector('[data-payout-error]');
    const dialog = document.getElementById('payout-dialog');
    const form = dialog?.querySelector('[data-payout-form]');
    const password = form?.querySelector('input[name="password"]');
    let target = null;
    let busy = false;

    const showError = (message) => {
        error.textContent = message;
        error.classList.toggle('hidden', !message);
    };
    const setBusy = (on) => {
        busy = on;
        for (const button of [...card.querySelectorAll('[data-payout-link]'), ...(form?.querySelectorAll('button') ?? [])]) button.disabled = on;
    };

    const go = async (typed) => {
        if (busy) return;
        setBusy(true);
        showError('');
        try {
            const { data } = await http.post(cfg[target], typed ? { password: typed } : {});
            if (!isSafePayoutUrl(data?.url)) throw new HttpError(500, 'Something went wrong on our side. Please try again.');
            cfg.password = false;
            window.location.assign(data.url);
        } catch (failure) {
            setBusy(false);
            if (failure instanceof HttpError && failure.first('password') && form) {
                cfg.password = true;
                if (!dialog.open) dialog.showModal();
                setFieldError(password, failure.first('password'));
                password.focus();
                return;
            }
            dialog?.close();
            showError(failure instanceof HttpError ? failure.first('payouts') || failure.message : 'Something went wrong. Please try again.');
        }
    };

    for (const button of card.querySelectorAll('[data-payout-link]')) {
        button.addEventListener('click', () => {
            target = button.dataset.payoutLink === 'dashboard' ? 'dashboard' : 'start';
            if (cfg.password && dialog) {
                password.value = '';
                setFieldError(password, '');
                dialog.showModal();
                password.focus();
                return;
            }
            go(null);
        });
    }

    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!password.value) {
            setFieldError(password, 'Please enter your password to confirm.');
            password.focus();
            return;
        }
        go(password.value);
    });
    password?.addEventListener('input', () => setFieldError(password, ''));
    dialog?.querySelector('[data-close-dialog]')?.addEventListener('click', () => dialog.close());

    // Back from Stripe's form: our server asks Stripe what the account can do now, then the page shows it.
    if (cfg.returning) {
        const clean = () => window.location.replace(window.location.pathname + '#payout-method');
        http.post(cfg.refresh, {}).then(clean, (failure) => {
            card.querySelector('[data-payout-checking]')?.remove();
            showError(failure instanceof HttpError ? failure.first('payouts') || failure.message : 'We could not check with Stripe. Please refresh the page.');
        });
    } else if (new URLSearchParams(window.location.search).get('connect') === 'dashboard') {
        toast('Test mode: with Stripe keys this opens your Stripe Express dashboard');
        window.history.replaceState(null, '', window.location.pathname);
    }
}

/**
 * The amount check the page does before asking for the password and code (UX only; the server checks again).
 * @returns {string} the message to show, or '' when it looks fine
 */
export function checkWithdrawal(cents, { available, min }) {
    if (cents === null) return 'Enter an amount like 250 or 250.50';
    if (cents < min) return `The minimum withdrawal is ${formatCents(min, { cents: 'never' })}`;
    if (cents > available) return `You can withdraw up to ${formatCents(available, { cents: 'always' })}`;
    return '';
}

function withdrawals() {
    const form = document.getElementById('withdraw-form');
    if (!form) return;

    const cfg = JSON.parse(form.dataset.withdraw);
    const input = document.getElementById('withdraw-amount');
    const history = document.getElementById('payout-history');
    const dialog = document.getElementById('withdraw-dialog');
    const confirm = dialog?.querySelector('[data-withdraw-confirm]');
    const password = confirm?.querySelector('input[name="password"]');
    const passwordBox = confirm?.querySelector('[data-withdraw-password]');
    const code = confirm?.querySelector('input[name="code"]');
    const problem = confirm?.querySelector('[data-withdraw-error]');
    let available = cfg.available;
    let pending = null; // { cents, key } — one key per withdrawal, reused when the same one is sent again
    let busy = false;

    const showProblem = (message) => {
        if (!problem) return;
        problem.textContent = message;
        problem.classList.toggle('hidden', !message);
    };
    const lockForm = () => {
        for (const el of form.querySelectorAll('input, button')) el.disabled = true;
    };

    form.querySelector('[data-withdraw-all]')?.addEventListener('click', () => {
        input.value = (Math.max(0, available) / 100).toFixed(2);
        setFieldError(input, '');
        input.focus();
    });
    input.addEventListener('input', () => setFieldError(input, ''));

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!cfg.enabled || !dialog) {
            toast('Withdrawals are not available right now', 'error');
            return;
        }
        const cents = dollarsToCents(input.value);
        const message = checkWithdrawal(cents, { available, min: cfg.min });
        setFieldError(input, message);
        if (message) {
            input.focus();
            return;
        }
        if (pending?.cents !== cents) pending = { cents, key: newIdempotencyKey() };
        dialog.querySelector('[data-withdraw-summary]').textContent = formatCents(cents, { cents: 'always' });
        showProblem('');
        if (password) setFieldError(password, '');
        setFieldError(code, '');
        code.value = '';
        dialog.showModal();
        (cfg.password && password ? password : code).focus();
    });

    for (const field of [password, code]) field?.addEventListener('input', () => setFieldError(field, ''));
    dialog?.querySelector('[data-close-dialog]')?.addEventListener('click', () => dialog.close());

    confirm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || !pending) return;
        const typed = code.value.trim();
        if (!/^\d{6}$/.test(typed)) {
            setFieldError(code, 'Enter the 6-digit code from your authenticator app.');
            code.focus();
            return;
        }
        if (cfg.password && password && !password.value) {
            setFieldError(password, 'Please enter your password to confirm.');
            password.focus();
            return;
        }

        busy = true;
        for (const button of confirm.querySelectorAll('button')) button.disabled = true;
        showProblem('');
        const body = { amount: (pending.cents / 100).toFixed(2), code: typed };
        if (password?.value) body.password = password.value;

        try {
            const { data, meta } = await http.post(cfg.url, body, { idempotencyKey: pending.key, timeout: 30000 });
            available = Number.isInteger(meta?.available_cents) ? meta.available_cents : available - pending.cents;
            pending = null;
            dialog.close();
            if (password) password.value = '';
            cfg.password = false;
            document.getElementById('available-amount').textContent = formatCents(available, { cents: 'always' });
            input.value = '';
            input.placeholder = (Math.max(0, available) / 100).toFixed(2);
            lockForm(); // one withdrawal at a time

            const row = document.createElement('li');
            row.id = `payout-${data.id}`;
            row.className = 'grid gap-x-4 gap-y-1 px-6 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center md:px-7';
            setHtml(row, html`
                <div class="min-w-0">
                    <p class="text-sm font-bold text-navy-950">${formatCents(data.amount_cents, { cents: 'always' })} <span class="font-semibold text-navy-400">· ${data.reference}</span></p>
                    <p class="mt-0.5 text-xs text-navy-500">Requested ${new Date(data.requested_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'America/Chicago' })} · ${data.destination ?? 'Your payout account'}</p>
                </div>
                <span class="justify-self-start rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800 sm:justify-self-end">${data.status_label}</span>`);
            history.querySelector('[data-empty]')?.remove();
            history.prepend(row);
            toast('Withdrawal requested — our team will review it');
        } catch (failure) {
            const error = failure instanceof HttpError ? failure : new HttpError(0, 'Something went wrong. Please try again.');
            if (error.first('password') && password) {
                cfg.password = true;
                passwordBox?.classList.remove('hidden');
                setFieldError(password, error.first('password'));
                password.focus();
            } else if (error.first('code')) {
                setFieldError(code, error.first('code'));
                code.value = '';
                code.focus();
            } else if (error.first('amount')) {
                dialog.close();
                setFieldError(input, error.first('amount'));
                input.focus();
            } else {
                showProblem(error.first('withdrawal') || error.message);
            }
        } finally {
            busy = false;
            for (const button of confirm.querySelectorAll('button')) button.disabled = false;
        }
    });
}

export default function ownerPayouts() {
    payoutAccount();
    withdrawals();
}
