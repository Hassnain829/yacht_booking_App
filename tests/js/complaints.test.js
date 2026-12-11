import { test } from 'node:test';
import assert from 'node:assert/strict';
import { checkReport, MAX_PHOTO_BYTES } from '../../resources/js/pages/account-trip.js';
import { fieldsFor } from '../../resources/js/pages/admin-complaints.js';

const photo = (type = 'image/jpeg', size = 2 * 1024 * 1024) => ({ type, size });
const valid = { category: 'cleanliness', description: 'The cabin was dirty and the cooler broken.', files: [], max: 5 };

test('a complete report passes the checks', () => {
    assert.deepEqual(checkReport(valid), { category: '', description: '', photos: '' });
    assert.deepEqual(checkReport({ ...valid, files: [photo(), photo('image/png'), photo('image/webp')] }).photos, '');
});

test('the report checks mirror the server rules', () => {
    assert.match(checkReport({ ...valid, category: '' }).category, /choose/);
    assert.match(checkReport({ ...valid, description: '   too short   ' }).description, /at least 20/);
    assert.match(checkReport({ ...valid, files: Array.from({ length: 6 }, () => photo()) }).photos, /Up to 5/);
    assert.match(checkReport({ ...valid, files: [photo('application/pdf')] }).photos, /JPG, PNG or WEBP/);
    assert.match(checkReport({ ...valid, files: [photo('image/jpeg', MAX_PHOTO_BYTES + 1)] }).photos, /10 MB/);
    assert.match(checkReport({ ...valid, files: Array.from({ length: 3 }, () => photo('image/jpeg', 9 * 1024 * 1024)) }).photos, /25 MB/);
});

test('each resolve outcome shows only the amounts it takes', () => {
    assert.deepEqual(fieldsFor('no_action'), []);
    assert.deepEqual(fieldsFor('deduction'), ['deduction']);
    assert.deepEqual(fieldsFor('refund'), ['refund']);
    assert.deepEqual(fieldsFor('deduction_and_refund'), ['deduction', 'refund']);
    assert.deepEqual(fieldsFor('reject'), []);
    assert.deepEqual(fieldsFor(''), []);
    assert.deepEqual(fieldsFor('__proto__'), []);
});
