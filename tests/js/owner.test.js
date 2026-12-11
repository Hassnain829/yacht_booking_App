import { test } from 'node:test';
import assert from 'node:assert/strict';
import { dollarsToCents, weekendRateCents, charterCents, ownerNetCents, estimateMonthlyCents } from '../../resources/js/lib/owner-estimate.js';
import { safeImageSrc } from '../../resources/js/lib/dom.js';
import { listingTitle } from '../../resources/js/lib/listing.js';

test('dollarsToCents parses what owners type, and rejects everything else', () => {
    assert.equal(dollarsToCents('380'), 38000);
    assert.equal(dollarsToCents(' 380.5 '), 38050);
    assert.equal(dollarsToCents('1,250.05'), 125005);
    assert.equal(dollarsToCents('0'), 0);
    for (const bad of ['', '-5', '1e3', '12.345', 'abc', '$380', '38 0', '12345678', null, undefined]) {
        assert.equal(dollarsToCents(bad), null, `"${bad}" should be rejected`);
    }
});

test('weekend rate is rounded to whole dollars (same as DemoOwner::charterCents)', () => {
    assert.equal(weekendRateCents(38000, 1500), 43700); // 380 × 1.15 = 437
    assert.equal(weekendRateCents(22500, 1000), 24800); // 247.5 → 248
    assert.equal(weekendRateCents(38000, 0), 38000);
});

test('charter uses the fixed duration price when set, else rate × hours', () => {
    const pricing = { hourlyCents: 38000, markupBp: 1500, fixedCents: { 4: 150000 } };
    assert.equal(charterCents(pricing, 3, false), 114000);
    assert.equal(charterCents(pricing, 3, true), 131100);
    assert.equal(charterCents(pricing, 4, true), 150000, 'fixed price ignores the weekend markup');
    assert.equal(charterCents({ hourlyCents: 38000, markupBp: 1500 }, 6, false), 228000);
});

test('owner net = charter − commission on the charter + cleaning fee in full', () => {
    // Same numbers as the PHP DemoOwnerTest: Friday 3-hour trip on Lady Grace.
    assert.equal(ownerNetCents(131100, 12000, 2000), 116880);
    assert.equal(ownerNetCents(114000, 12000, 2000), 103200);
    assert.equal(ownerNetCents(0, 0, 2000), 0);
});

test('safeImageSrc allows raster data URLs and safe URLs only', () => {
    const png = 'data:image/png;base64,iVBORw0KGgo=';
    assert.equal(safeImageSrc(png), png);
    assert.equal(safeImageSrc('data:image/jpeg;base64,/9j/4AAQ'), 'data:image/jpeg;base64,/9j/4AAQ');
    assert.equal(safeImageSrc('/images/boat.jpg'), '/images/boat.jpg');
    assert.equal(safeImageSrc('http://localhost:8000/images/boat.jpg'), 'http://localhost:8000/images/boat.jpg');
    for (const bad of ['data:image/svg+xml;base64,PHN2Zz4=', 'data:text/html;base64,PHNjcmlwdD4=', 'javascript:alert(1)', '//evil.com/x.png', 'data:image/png;base64,abc"onerror="x']) {
        assert.equal(safeImageSrc(bad), '#', bad);
    }
});

test('listingTitle falls back to year + make + model, then "Untitled boat"', () => {
    assert.equal(listingTitle({ title: 'Lady Grace' }), 'Lady Grace');
    assert.equal(listingTitle({ title: '  ', specs: { year: '2021', make: 'Cobalt', model: 'R30' } }), '2021 Cobalt R30');
    assert.equal(listingTitle({ specs: { year: '2021', make: 'Other', model: 'Custom' } }), '2021 Custom');
    assert.equal(listingTitle({}), 'Untitled boat');
    assert.equal(listingTitle(null), 'Untitled boat');
});

test('the start page estimate matches the PHP EarningsEstimate (Phase6/ListingStartTest)', () => {
    const table = {
        hourly_by_length: [
            { max_ft: 24, hourly_cents: 15000 }, { max_ft: 32, hourly_cents: 22500 }, { max_ft: 40, hourly_cents: 32500 },
            { max_ft: 50, hourly_cents: 45000 }, { max_ft: 65, hourly_cents: 65000 }, { max_ft: 400, hourly_cents: 100000 },
        ],
        booked_hours_per_month: 24,
        newer_boat_years: 10,
        newer_boat_bonus_bp: 1000,
    };
    assert.equal(estimateMonthlyCents(38, 2020, table, 2000, 2026), 686400);
    assert.equal(estimateMonthlyCents(38, 2010, table, 2000, 2026), 624000);
    assert.equal(estimateMonthlyCents('20', '', table, 2000, 2026), 288000);
    assert.equal(estimateMonthlyCents(500, null, table, 2000, 2026), 1920000);
    assert.equal(estimateMonthlyCents('', 2020, table, 2000, 2026), null);
});

test('a payout link may only lead to Stripe or back to our own site (7.1)', async () => {
    const { isSafePayoutUrl } = await import('../../resources/js/pages/owner-payouts.js');
    const origin = 'https://chicagoyachtbooking.com';
    assert.equal(isSafePayoutUrl('https://connect.stripe.com/setup/e/acct_1/abc', origin), true);
    assert.equal(isSafePayoutUrl('https://stripe.com/x', origin), true);
    assert.equal(isSafePayoutUrl('/owner/payouts?connect=return', origin), true);
    assert.equal(isSafePayoutUrl('http://connect.stripe.com/setup', origin), false, 'never plain http');
    assert.equal(isSafePayoutUrl('https://connect.stripe.com.evil.example/setup', origin), false);
    assert.equal(isSafePayoutUrl('https://evilstripe.com/', origin), false);
    assert.equal(isSafePayoutUrl('javascript:alert(1)', origin), false);
    assert.equal(isSafePayoutUrl(undefined, origin), false);
});
