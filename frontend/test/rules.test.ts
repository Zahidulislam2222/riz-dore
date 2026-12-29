import assert from 'node:assert/strict';
import { test } from 'node:test';
import { firstMissing, shownCents, toChoice } from '../src/choices.ts';
import type { Group } from '../src/choices.ts';
import { money } from '../src/data.ts';
import { looksLikePostcode } from '../src/postcode.ts';

const group = (id: string, min: number, ...cents: number[]): Group => ({ id, min, max: 2, message: id, chosen: cents.map((value, index) => ({ id: `${id}${index}`, cents: value })) });

test('the first group without an answer is found, optional groups never block', () => {
	assert.equal(firstMissing([group('side', 1, 150), group('extra', 0), group('spice', 1)])?.id, 'spice');
	assert.equal(firstMissing([group('side', 1, 0), group('extra', 0)]), undefined);
});

test('the shown price counts choices and quantity in whole cents', () => {
	assert.equal(shownCents(1699, [group('side', 1, 150), group('extra', 0, 100, 450)], 3), 7197);
});

test('empty groups are not sent and the note is trimmed', () => {
	assert.deepEqual(toChoice([group('side', 1, 0), group('extra', 0)], '  sans sel '), { choices: { side: ['side0'] }, note: 'sans sel' });
});

test('money looks the same as on the server', () => {
	assert.equal(money(2399, 'fr'), '23,99\u00a0$');
	assert.equal(money(123450, 'fr'), '1\u00a0234,50\u00a0$');
	assert.equal(money(123450, 'en'), '$1,234.50');
	assert.equal(money(5, 'en'), '$0.05');
});

test('postal codes', () => {
	for (const good of ['H2L 1A1', 'h2l1a1', 'H2L', ' h2l-1a1 ']) {
		assert.ok(looksLikePostcode(good), good);
	}
	for (const bad of ['', '12345', 'H2L 1A', 'HHH 111']) {
		assert.ok(!looksLikePostcode(bad), bad);
	}
});
