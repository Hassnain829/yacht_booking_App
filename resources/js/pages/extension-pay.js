import { html, setHtml } from '../lib/dom.js';
import { http, HttpError, newIdempotencyKey } from '../lib/http.js';
import { toast } from '../lib/toast.js';
import { formatCents } from '../lib/money.js';
import { renderIcons } from '../lib/icons.js';
import { setFieldError } from '../ui/field-errors.js';

/**
 * Pay for a trip extension (PLAN §7.9, 8.5) — the checkout's payment step without the trip choices. The browser
 * never prices anything: the total is the hold's (QuoteService on the server). "Pay" asks POST …/pay for the payment,
 * then Stripe confirms the card (a saved card in one tap, or the Payment Element; 3-D Secure as usual) and the
 * return page asks Stripe — or, locally, the fake gateway's test card sends only its brand, last 4 and expiry. The
 * hold timer counts down to the server's hold expiry; then the page reloads (the server sends the guest back).
 */
const digits = (value) => String(value).replace(/\D/g, '');
const DECLINE_CARD = '4000000000000002';

function luhn(number) {
    let sum = 0;
    let double = false;
    for (let i = number.length - 1; i >= 0; i--) {
        let n = Number(number[i]);
        if (double) {
            n *= 2;
            if (n > 9) n -= 9;
        }
        sum += n;
        double = !double;
    }
    return number.length >= 13 && sum % 10 === 0;
}

function cardBrand(number) {
    if (/^4/.test(number)) return 'Visa';
    if (/^(5[1-5]|2[2-7])/.test(number)) return 'Mastercard';
    if (/^3[47]/.test(number)) return 'Amex';
    if (/^6(011|5)/.test(number)) return 'Discover';
    return 'Card';
}

export default function extensionPay() {
    const form = document.getElementById('extension-form');
    if (!form) return;

    const data = JSON.parse(form.dataset.extension);
    const F = form.elements;
    const payButton = document.getElementById('pay-btn');
    const pageError = form.querySelector('[data-checkout-error]');
    let paying = false;

    const showPageError = (message) => {
        pageError.textContent = message ?? '';
        pageError.hidden = !message;
        if (message) pageError.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };
    const failure = (error) => (error instanceof HttpError ? Object.values(error.errors)[0]?.[0] ?? error.message : 'Something went wrong. Please try again.');
    const savedCard = () => form.querySelector('input[name="card"]:checked:not([value=""])');
    const saveBox = F.save_card;

    /* Stripe's Payment Element (only with the Stripe driver) */
    let stripe = null;
    let elements = null;
    if (data.provider === 'stripe') {
        if (typeof window.Stripe !== 'function' || !data.publishableKey) {
            showPageError('The payment form could not load. Please refresh the page.');
        } else {
            stripe = window.Stripe(data.publishableKey);
            elements = stripe.elements({
                mode: 'payment',
                amount: data.amountCents,
                currency: data.currency,
                appearance: { theme: 'stripe', variables: { colorPrimary: '#0a1a2f', borderRadius: '12px' } },
            });
            elements.create('payment', { layout: 'tabs' }).mount('#payment-element');
        }
    }
    const syncSave = () => elements?.update({ setupFutureUsage: !savedCard() && saveBox?.checked ? 'off_session' : null });
    saveBox?.addEventListener('change', syncSave);

    const newCard = form.querySelector('[data-new-card]');
    form.querySelector('[data-saved-cards]')?.addEventListener('change', () => {
        newCard.classList.toggle('hidden', Boolean(savedCard()));
        form.querySelector('[data-card-error]')?.classList.add('hidden');
        syncSave();
    });

    /* Test card (fake gateway only) */
    const card = form.querySelector('[data-test-card]')
        ? { number: form.querySelector('[data-card="number"]'), exp: form.querySelector('[data-card="exp"]'), cvc: form.querySelector('[data-card="cvc"]'), zip: form.querySelector('[data-card="zip"]') }
        : null;
    const paintBrand = () => {
        const brand = cardBrand(digits(card.number.value));
        const badge = document.getElementById('card-brand');
        badge.textContent = brand;
        badge.className = `absolute right-3 top-1/2 -translate-y-1/2 rounded-md px-2 py-1 text-[10px] font-extrabold uppercase tracking-wider ${brand === 'Card' ? 'bg-navy-50 text-navy-400' : 'bg-navy-950 text-white'}`;
        return brand;
    };
    const rules = card
        ? [
              [card.number, (v) => luhn(digits(v)), 'Enter a valid card number'],
              [
                  card.exp,
                  (v) => {
                      const m = v.match(/^(\d{2})\s*\/\s*(\d{2})$/);
                      if (!m) return false;
                      const month = Number(m[1]);
                      return month >= 1 && month <= 12 && new Date(2000 + Number(m[2]), month, 0, 23, 59) >= new Date();
                  },
                  'Invalid date',
              ],
              [card.cvc, (v) => /^\d{3,4}$/.test(v), '3–4 digits'],
              [card.zip, (v) => digits(v).length >= 5, 'Required'],
          ]
        : [];
    const check = ([field, ok, message]) => {
        const valid = ok(field.value);
        setFieldError(field, valid ? '' : message);
        return valid;
    };
    if (card) {
        card.number.addEventListener('input', () => {
            card.number.value = digits(card.number.value).slice(0, 16).replace(/(.{4})/g, '$1 ').trim();
            paintBrand();
        });
        card.exp.addEventListener('input', (event) => {
            let v = digits(card.exp.value).slice(0, 4);
            if (v.length >= 3) v = `${v.slice(0, 2)} / ${v.slice(2)}`;
            else if (v.length === 2 && event.inputType !== 'deleteContentBackward') v = `${v} / `;
            card.exp.value = v;
        });
        card.cvc.addEventListener('input', () => (card.cvc.value = digits(card.cvc.value).slice(0, 4)));
        document.getElementById('fill-demo')?.addEventListener('click', () => {
            card.number.value = '4242 4242 4242 4242';
            card.exp.value = `12 / ${String((new Date().getFullYear() + 2) % 100).padStart(2, '0')}`;
            card.cvc.value = '123';
            card.zip.value = '60601';
            paintBrand();
            rules.forEach(check);
        });
    }

    const setPaying = (on) => {
        paying = on;
        payButton.disabled = on;
        if (on) {
            setHtml(payButton, html`<span class="spinner"></span><span>Processing payment…</span>`);
            return;
        }
        setHtml(payButton, html`<i data-lucide="lock" class="h-5 w-5"></i><span id="pay-label">Pay ${formatCents(data.amountCents)} & extend</span>`);
        renderIcons(payButton);
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (paying) return;
        const saved = savedCard();
        const current = saved ? [] : rules;
        const results = current.map(check);
        if (!results.every(Boolean)) {
            current[results.indexOf(false)][0].focus();
            toast('Please check the highlighted fields', 'error');
            return;
        }
        showPageError(null);
        setPaying(true);
        try {
            if (elements && !saved) {
                syncSave();
                const { error: incomplete } = await elements.submit();
                if (incomplete) throw new Error(incomplete.message);
            }
            const { data: payment } = await http.post(data.urls.pay, { card: saved?.value ?? null, save_card: !saved && Boolean(saveBox?.checked) }, { idempotencyKey: newIdempotencyKey() });

            if (payment.provider === 'stripe') {
                const { error, paymentIntent } = await stripe.confirmPayment(
                    payment.payment_method
                        ? { clientSecret: payment.client_secret, confirmParams: { return_url: payment.return_url, payment_method: payment.payment_method }, redirect: 'if_required' }
                        : { elements, clientSecret: payment.client_secret, confirmParams: { return_url: payment.return_url }, redirect: 'if_required' },
                );
                if (error) throw new Error(error.message ?? 'Your card was not charged. Please try again.');
                if (paymentIntent) window.location.assign(payment.return_url); // the server asks Stripe and confirms
                return;
            }

            const test = saved
                ? { brand: saved.dataset.brand, last4: saved.dataset.last4, decline: false, exp_month: Number(saved.dataset.expMonth), exp_year: Number(saved.dataset.expYear) }
                : (() => {
                      const number = digits(card.number.value);
                      const [month, year] = card.exp.value.split('/').map((part) => Number(digits(part)));
                      return { brand: paintBrand(), last4: number.slice(-4), decline: number === DECLINE_CARD, exp_month: month, exp_year: 2000 + year };
                  })();
            const { data: result } = await http.post(payment.test_card_url, test, { idempotencyKey: newIdempotencyKey() });
            window.location.assign(result.redirect);
        } catch (error) {
            setPaying(false);
            if (error instanceof HttpError && error.first('extension')) {
                window.location.reload(); // the hold ended: the server sends the guest back to the trip
                return;
            }
            showPageError(error instanceof HttpError ? failure(error) : error.message);
        }
    });

    /* Hold timer (the server's hold expiry, on the server's clock) */
    const timer = document.getElementById('hold-timer');
    if (timer && data.holdExpiresAt) {
        const offset = Date.parse(data.serverNow) - Date.now();
        const expiresAt = Date.parse(data.holdExpiresAt);
        let interval = null;
        const tick = () => {
            const left = Math.max(0, Math.round((expiresAt - (Date.now() + offset)) / 1000));
            timer.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
            if (left === 0) {
                clearInterval(interval);
                if (!paying) window.location.reload();
            }
        };
        interval = setInterval(tick, 1000);
        tick();
    }
}
