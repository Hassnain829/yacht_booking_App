import { test } from 'node:test';
import assert from 'node:assert/strict';
import { methodFields } from '../../resources/js/pages/admin-payouts.js';

test('the withdrawal amount check mirrors the server rules (7.5)', async () => {
    const { checkWithdrawal } = await import('../../resources/js/pages/owner-payouts.js');
    const limits = { available: 120000, min: 5000 };
    assert.equal(checkWithdrawal(50000, limits), '');
    assert.equal(checkWithdrawal(5000, limits), '');
    assert.equal(checkWithdrawal(120000, limits), '');
    assert.match(checkWithdrawal(null, limits), /like 250/);
    assert.match(checkWithdrawal(4999, limits), /minimum withdrawal is \$50/);
    assert.match(checkWithdrawal(120001, limits), /up to \$1,200\.00/);
    assert.match(checkWithdrawal(6000, { available: -3000, min: 5000 }), /up to/);
});

test('the bank transfer reference is shown only for a manual payment', () => {
    assert.deepEqual(methodFields('manual'), ['manual']);
    assert.deepEqual(methodFields('stripe_connect'), []);
    assert.deepEqual(methodFields(''), []);
    assert.deepEqual(methodFields('__proto__'), []);
    assert.deepEqual(methodFields('constructor'), []);
});
