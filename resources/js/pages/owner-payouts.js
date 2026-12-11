/**
 * Payouts.
 *
 * The payout account (7.1, Stripe Connect Express): "Connect payouts" / "Continue setup" / "Manage on Stripe" ask
 * for the password when the server says it is due (the dialog), POST through lib/http.js and go to the one-time
 * Stripe link the server answers with — only ever stripe.com or our own site. Back from Stripe's form
 * (?connect=return / refresh) the page asks the server to check with Stripe, then reloads without the query.
 *
 * Withdrawal form (UX checks only). Still Phase 1 demo: nothing is sent — the request is shown in the history list.
 * 7.5: POST /owner/payouts with an idempotency key; the server checks the available balance, the $50 minimum,
 * Stripe Connect, 2FA, password confirmation and paused payouts.
 */
import { http, HttpError } from '../lib/http.js';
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

export default function ownerPayouts() {
    payoutAccount();

    const form = document.getElementById('withdraw-form');
    if (!form) return;

    const cfg = JSON.parse(form.dataset.withdraw);
    const input = document.getElementById('withdraw-amount');
    const history = document.getElementById('payout-history');
    let available = cfg.available;

    form.querySelector('[data-withdraw-all]')?.addEventListener('click', () => {
        input.value = (available / 100).toFixed(2);
        setFieldError(input, '');
        input.focus();
    });

    input.addEventListener('input', () => setFieldError(input, ''));

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (!cfg.enabled) {
            toast('Withdrawals are not available right now', 'error');
            return;
        }
        const cents = dollarsToCents(input.value);
        let message = '';
        if (cents === null) message = 'Enter an amount like 250 or 250.50';
        else if (cents < cfg.min) message = `The minimum withdrawal is ${formatCents(cfg.min, { cents: 'never' })}`;
        else if (cents > available) message = `You can withdraw up to ${formatCents(available, { cents: 'always' })}`;
        setFieldError(input, message);
        if (message) {
            input.focus();
            return;
        }

        available -= cents;
        document.getElementById('available-amount').textContent = formatCents(available, { cents: 'always' });
        input.placeholder = (available / 100).toFixed(2);
        input.value = '';

        const row = document.createElement('li');
        row.className = 'grid gap-x-4 gap-y-1 px-6 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center md:px-7';
        setHtml(row, html`
            <div class="min-w-0">
                <p class="text-sm font-bold text-navy-950">${formatCents(cents, { cents: 'always' })} <span class="font-semibold text-navy-400">· New request</span></p>
                <p class="mt-0.5 text-xs text-navy-500">Requested ${new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })} · ${cfg.method ?? 'Bank transfer'}</p>
            </div>
            <span class="justify-self-start rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800 sm:justify-self-end">Requested</span>`);
        history.querySelector('[data-empty]')?.remove();
        history.prepend(row);

        if (available < cfg.min) {
            for (const el of form.querySelectorAll('input, button')) el.disabled = true;
        }
        toast('Withdrawal requested — our team will review it (demo: nothing was sent)');
    });
}
