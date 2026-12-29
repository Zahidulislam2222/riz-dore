import { expect, test } from '@playwright/test';
import { addMeal, arrived, chooseTime, clearLimits, fillCard, fillCheckout, mailFor, openCart, say, send, settled, wp } from './site.ts';

test.beforeEach(() => {
	clearLimits();
});

for (const language of ['fr', 'en'] as const) {
	test(`${language}: from the home page to a pickup order, its email and the kitchen`, async ({ page }) => {
		await page.goto(say[language].home);
		await page.locator('.hero [data-order]').click();
		await expect(page).toHaveURL(new RegExp(`${say[language].menu}$`));
		await addMeal(page, language);
		const cart = await openCart(page);
		await expect(cart.locator('.is-total')).toContainText(say[language].total);
		await cart.locator('[data-checkout]').click();
		await expect(cart.getByRole('alert')).toBeVisible();
		await chooseTime(cart);
		await cart.locator('[data-checkout]').click();
		await expect(page.locator('.rd-fulfilment')).toBeVisible();
		await expect(page.locator('main')).toContainText(say[language].pay.pickup);
		await expect(page.locator('main')).not.toContainText(say[language].pay.delivery);
		await fillCheckout(page, 'pickup');
		await send(page);
		const order = await arrived(page, language);
		await expect(page.locator('.receipt')).toContainText(say[language].total);

		const mail = await mailFor(order, 'client.essai@example.com');
		expect(mail.subject).toContain(say[language].subject);
		for (const part of [say[language].dish, say[language].side, say[language].spice, say[language].total]) {
			expect(mail.html).toContain(part);
		}
		expect(mail.subject + mail.html).not.toMatch(/factur|invoice/i);
		expect(wp('eval', `foreach ( \\RizDore\\Ordering\\Kitchen\\Kitchen::board() as $card ) { if ( ${order} === $card["id"] ) { echo $card["state"], $card["collect"] ? " collect" : ""; } }`)).toBe('new collect');
	});
}

test('delivery with cash: price by postal code, minimum and address', async ({ page }) => {
	await addMeal(page, 'fr');
	const cart = await openCart(page);
	await cart.getByLabel('Livraison').check();
	await expect(cart.locator('#panier-postcode')).toBeVisible();
	await settled(cart);
	await cart.locator('#panier-postcode').fill('bonjour');
	await cart.locator('.field-row button').click();
	await expect(cart.locator('#panier-postcode-error')).toBeVisible();
	await cart.locator('#panier-postcode').fill('H4B 1R6');
	await cart.locator('.field-row button').click();
	await expect(cart).toContainText('H4B');
	await expect(cart.locator('[data-checkout]')).toBeDisabled();
	await settled(cart);
	await cart.locator('#panier-postcode').fill('H2L 1A1');
	await cart.locator('.field-row button').click();
	await expect(cart).toContainText('3,01');
	await settled(cart);
	await cart.locator('[data-focus^="more-"]').click();
	await expect(cart.locator('.totals')).toContainText('3,99');
	await settled(cart);
	await expect(cart.locator('[data-checkout]')).toBeEnabled();
	await chooseTime(cart);
	await cart.locator('[data-checkout]').click();
	await expect(page.locator('main')).toContainText(say.fr.pay.delivery);
	await fillCheckout(page, 'delivery');
	await send(page);
	await arrived(page, 'fr');
	await expect(page.locator('.receipt .is-total')).toContainText('43,66');
});

test('card: declined, then another time and another card, one order and one place', async ({ page }) => {
	test.skip(!wp('eval', 'echo \\RizDore\\Ordering\\Payment\\Payments::stripe_ready() ? "yes" : "";'), 'No Stripe test keys');
	await addMeal(page, 'en');
	const cart = await openCart(page);
	await chooseTime(cart, 5);
	await cart.locator('[data-checkout]').click();
	await fillCheckout(page, 'pickup', 'carte.essai@example.com');
	await fillCard(page, '4000000000000002');
	await send(page);
	await expect(page.locator('.wc-block-components-notice-banner.is-error')).toContainText('declined', { timeout: 45_000 });
	const saved = page.waitForResponse((response) => response.url().includes('wc/store') && response.request().method() === 'POST');
	await page.locator('#commande-hour').selectOption({ index: 7 });
	await saved;
	await page.waitForTimeout(1500);
	await fillCard(page, '4242424242424242');
	await send(page);
	const order = await arrived(page, 'en');
	await expect(page.locator('main')).toContainText(say.en.paid);
	const facts = wp('eval', `global $wpdb; $o = wc_get_order( ${order} ); echo wp_json_encode( array( $o->get_status(), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rd_slot_hold h JOIN {$wpdb->prefix}rd_kitchen k USING (order_id) WHERE h.order_id = ${order}" ), count( wc_get_orders( array( "billing_email" => "carte.essai@example.com", "status" => "processing", "limit" => -1, "date_created" => ">" . ( time() - 80 ) ) ) ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rd_slot_hold WHERE state = 'held'" ) ) );`);
	expect(facts).toBe('["processing",1,1,0]');
});

test('a time that fills while the page is open is refused before payment', async ({ page }) => {
	await addMeal(page, 'fr');
	const cart = await openCart(page);
	await chooseTime(cart, 9);
	const slot = await cart.locator('#panier-hour').inputValue();
	await cart.locator('[data-checkout]').click();
	await fillCheckout(page, 'pickup');
	wp('eval', `global $wpdb; $wpdb->query( "UPDATE {$wpdb->prefix}rd_slot SET reserved = capacity WHERE id = ${slot}" );`);
	await send(page);
	await expect(page.locator('.wc-block-components-notice-banner.is-error')).toBeVisible({ timeout: 30_000 });
	await expect(page.locator(`#commande-hour option[value="${slot}"]`)).toHaveCount(0);
	wp('eval', `global $wpdb; $wpdb->query( "UPDATE {$wpdb->prefix}rd_slot SET reserved = 0 WHERE id = ${slot}" );`);
	await page.locator('#commande-hour').selectOption({ index: 3 });
	await page.waitForTimeout(1500);
	await send(page);
	await arrived(page, 'fr');
});
