import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { addMeal, clearLimits, openCart, say, sendForm, setting, settled, wp } from './site.ts';

const total = (page: Page) => page.evaluate(async () => ((await (await fetch('/wp-json/wc/store/v1/cart')).json()) as { totals: { total_price: string } }).totals.total_price);

test('"+" adds a simple dish without leaving the page and the total is the server\'s', async ({ page }) => {
	await page.goto('/menu/');
	const card = page.locator('.dish', { hasText: say.fr.simple });
	await card.locator('[data-add]').click();
	await expect(page.locator('[data-toast]')).toContainText(say.fr.simple);
	await expect(page.locator('[data-cart-label]')).toHaveText('Panier (1)');
	await expect(page).toHaveURL('/menu/');
	const cart = await openCart(page);
	await expect(cart.locator('.is-total')).toContainText('4,59');
	expect(await total(page)).toBe('459');
	await cart.locator('[data-focus^="less-"]').click();
	await expect(cart.locator('.empty')).toBeVisible();
});

test('adding works from a page with an old security code', async ({ page }) => {
	await page.route('**/wc/store/v1/cart', async (route) => {
		const response = await route.fetch();
		const old = !page.url().includes('fresh');
		await route.fulfill({ response, headers: { ...response.headers(), ...(old ? { nonce: '0123456789' } : {}) } });
		await page.unroute('**/wc/store/v1/cart');
	});
	await page.goto('/menu/');
	await page.waitForTimeout(800);
	const refused = page.waitForResponse((response) => response.url().includes('add-item') && [401, 403].includes(response.status()));
	await page.locator('.dish', { hasText: say.fr.simple }).locator('[data-add]').click();
	await refused;
	await expect(page.locator('[data-cart-label]')).toHaveText('Panier (1)');
});

test('a broken connection says so and never adds twice', async ({ page }) => {
	await page.goto('/menu/');
	await page.waitForTimeout(800);
	let tries = 0;
	await page.route('**/cart/add-item', async (route) => {
		tries++;
		// The server receives the order, the answer is lost.
		await route.fetch();
		await route.abort();
	});
	await page.locator('.dish', { hasText: say.fr.simple }).locator('[data-add]').click();
	await expect(page.locator('[data-toast]')).not.toBeEmpty();
	expect(tries).toBe(1);
	await expect(page.locator('[data-cart-label]')).toHaveText('Panier (1)');
});

test('the dish opens from its card and closes with Back, Escape and the button', async ({ page }) => {
	await page.goto('/menu/');
	const open = async () => {
		await page.getByRole('link', { name: say.fr.dish }).click();
		await expect(page.locator('#plat')).toBeVisible();
	};
	await open();
	const lengths = await page.evaluate(() => document.getAnimations().map((animation) => Number(animation.effect?.getComputedTiming().duration)));
	expect(Math.max(...lengths)).toBeLessThanOrEqual(300);
	await page.goBack();
	await expect(page.locator('#plat')).toBeHidden();
	await expect(page).toHaveURL('/menu/');
	await open();
	await page.keyboard.press('Escape');
	await expect(page.locator('#plat')).toBeHidden();
	await open();
	await page.locator('#plat .close').click();
	await expect(page.locator('#plat')).toBeHidden();
	await expect(page.getByRole('link', { name: say.fr.dish })).toBeFocused();
});

test('with reduced motion the dish only fades', async ({ page }) => {
	await page.emulateMedia({ reducedMotion: 'reduce' });
	await page.goto('/menu/');
	await page.getByRole('link', { name: say.fr.dish }).click();
	const moves = await page.evaluate(() => document.getAnimations().flatMap((animation) => (animation.effect as KeyframeEffect).getKeyframes()).some((frame) => 'transform' in frame));
	expect(moves).toBe(false);
});

test('a missing choice is named and focused', async ({ page }) => {
	await page.goto('/menu/');
	await page.getByRole('link', { name: say.fr.dish }).click();
	await page.locator('#plat [type=submit]').click();
	await expect(page.locator('#plat fieldset [role=alert]')).toBeVisible();
	await expect(page.locator('#plat fieldset').first().locator('input').first()).toBeFocused();
});

test('ordering works with the keyboard only', async ({ page }) => {
	await page.goto('/menu/');
	await page.getByRole('link', { name: say.fr.dish }).focus();
	await page.keyboard.press('Enter');
	const dialog = page.locator('#plat');
	await dialog.locator('fieldset').first().locator('input').first().focus();
	await page.keyboard.press('Space');
	await page.keyboard.press('Tab');
	await page.keyboard.press('Space');
	await dialog.locator('[type=submit]').focus();
	await page.keyboard.press('Enter');
	await expect(dialog).toBeHidden();
	await expect(page.locator('[data-cart-label]')).toHaveText('Panier (1)');
	await page.locator('[data-open-cart]').focus();
	await page.keyboard.press('Enter');
	const cart = page.locator('#panier');
	await expect(cart.locator('#panier-hour')).toBeVisible();
	await settled(cart);
	await cart.locator('[data-focus^="more-"]').focus();
	await page.keyboard.press('Enter');
	await expect(cart.locator('output')).toHaveText('2');
	await expect(cart.locator('[data-focus^="more-"]')).toBeFocused();
});

test('the guide answers, links a dish, and says so when it is down', async ({ page }) => {
	clearLimits();
	await page.goto('/menu/');
	await page.locator('[data-open-guide]').click();
	const guide = page.locator('#guide');
	await page.route('**/rd/v1/guide', (route) => route.fulfill({ json: { status: 'answered', answer: 'Oui <b>bien sûr</b>', source: 'rules', dishes: [{ id: Number(wp('eval', 'echo \\RizDore\\Ordering\\Menu\\Dishes::by_code( "demi-poulet-grille" )->id();')), name: 'Demi-poulet grillé', price: '19,99 $' }] } }));
	await guide.locator('textarea').fill('Une question');
	await page.keyboard.press('Enter');
	await expect(guide.locator('.guide-answer p')).toHaveText('Oui <b>bien sûr</b>');
	await page.unroute('**/rd/v1/guide');
	await page.route('**/rd/v1/guide', (route) => route.abort());
	await guide.locator('textarea').fill('Encore une');
	await page.keyboard.press('Enter');
	await expect(guide.locator('.guide-answer').last()).toContainText('514 555-0142');
	await guide.getByRole('button', { name: /Demi-poulet/ }).click();
	await expect(page.locator('#plat')).toContainText('Demi-poulet grillé');
});

test('kitchen: sign in, sound for a new order, stages, and a warning when the connection is lost', async ({ page, browser }) => {
	clearLimits();
	const password = setting('KITCHEN_PASSWORD');
	await page.setViewportSize({ width: 1280, height: 800 });
	await page.goto('/cuisine/');
	await expect(page.locator('[data-board]')).toHaveCount(0);
	await page.locator('main a').first().click();
	await page.locator('#f-name').fill('cuisine');
	await page.locator('#f-password').fill(password);
	await sendForm(page, page.locator('form:has(#f-password) [type=submit]'));
	await expect(page).toHaveURL('/cuisine/');
	await page.locator('[data-start] button').click();
	await expect(page.locator('[data-board]')).toBeVisible();
	await page.waitForTimeout(1500);
	const rings = Number((await page.locator('body').getAttribute('data-rings')) ?? 0);

	const id = wp('eval', '$o = wc_create_order( array( "status" => "pending" ) ); $o->add_product( \\RizDore\\Ordering\\Menu\\Dishes::by_code( "limonade-gingembre" )->product ); $o->set_billing_first_name( "Sonnerie" ); $o->set_payment_method( "cod" ); $o->calculate_totals(); $s = \\RizDore\\Ordering\\Slots\\Slots::open( "pickup" )[20]; $o->update_meta_data( "_rd_slot_at", $s["at"]->format( "Y-m-d H:i:s" ) ); $o->save(); \\RizDore\\Ordering\\Slots\\Holds::reserve( $o->get_id(), $s["id"] ); $o->update_status( "processing" ); echo $o->get_id();');
	const ticket = page.locator(`[data-order="${id}"]`);
	await expect(ticket).toBeVisible({ timeout: 15_000 });
	expect(Number(await page.locator('body').getAttribute('data-rings'))).toBe(rings + 1);
	for (const [step, column] of [['new', 'accepted'], ['accepted', 'ready'], ['ready', 'done']] as const) {
		await ticket.locator(`[data-move="${step}"]`).click();
		await expect(page.locator(`[data-column="${column}"] [data-order="${id}"]`)).toBeVisible();
	}
	const admin = await page.request.get('/wp-admin/admin.php?page=wc-orders');
	expect(admin.status() >= 400 || !admin.url().includes('page=wc-orders')).toBe(true);

	await page.route('**/kitchen/**', (route) => route.abort());
	await expect(page.locator('[data-offline]')).toBeVisible({ timeout: 45_000 });
	await page.unroute('**/kitchen/**');
	await expect(page.locator('[data-offline]')).toBeHidden({ timeout: 15_000 });

	// The security code of a long shift runs out: the screen takes a new one and stays open.
	let refused = 0;
	await page.route('**/kitchen/orders', (route) => (refused++ === 0 ? route.fulfill({ status: 403, contentType: 'application/json', body: '{}' }) : route.continue()));
	await expect.poll(() => refused, { timeout: 30_000 }).toBeGreaterThan(1);
	await page.unroute('**/kitchen/orders');
	await expect(page.locator('[data-board]')).toBeVisible();
	await expect(page.locator('[data-signed-out]')).toBeHidden();

	// The sign-in itself is gone: a clear alarm instead of a silent screen.
	await page.context().clearCookies();
	await expect(page.locator('[data-signed-out]')).toBeVisible({ timeout: 30_000 });
	await browser.contexts()[0]?.clearCookies();
});

test('the cart survives a visit to another page and the other language', async ({ page }) => {
	await addMeal(page, 'fr');
	await page.goto('/en/menu/');
	await expect(page.locator('[data-cart-label]')).toHaveText('Cart (1)');
	const cart = await openCart(page);
	await expect(cart).toContainText(say.en.dish);
	await expect(cart).toContainText(say.en.side);
});
