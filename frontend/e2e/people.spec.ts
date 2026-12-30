import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { addMeal, arrived, axe, chooseTime, clearLimits, emptyMailbox, fillCard, fillCheckout, mailFor, openCart, openedCart, orderMeal, person, say, send, sendForm, signIn, wp } from './site.ts';

const forget = (email: string): string => wp('eval', `require_once ABSPATH . 'wp-admin/includes/user.php'; $u = get_user_by( 'email', '${email}' ); if ( $u ) { wp_delete_user( $u->ID ); }`);
const move = (id: string, from: string): string => wp('eval', `echo \\RizDore\\Ordering\\Kitchen\\Kitchen::move( ${id}, '${from}', 0 ) ? 'yes' : 'no';`);
const button = (page: Page, form: string) => page.locator(`form:has(input[value="${form}"]) button[type=submit]`);
const password = 'une phrase pour les essais';
const good = (page: Page) => page.locator('.notice.is-good');

test.beforeEach(() => {
	clearLimits();
});

for (const language of ['fr', 'en'] as const) {
	const account = language === 'en' ? '/en/account/' : '/compte/';

	test(`${language}: customer registers, saves an address, orders, follows the order and orders again`, async ({ page }) => {
		// Waits several times for the tracking page to update by itself, and a test machine can be slow.
		test.setTimeout(180_000);
		const email = `client-${language}@example.com`;
		forget(email);
		await page.goto(`${account}?vue=inscription`);
		await page.locator('#f-first-name').fill('Nour');
		await page.locator('#f-email').fill(email);
		await page.locator('#f-password').fill(password);
		await sendForm(page, button(page, 'register'));
		await expect(page.locator('h1')).toContainText('Nour');
		await page.goto(`${account}?vue=profil`);
		await page.locator('#f-last-name').fill('Tremblay');
		await page.locator('#f-phone').fill('514 555-0177');
		await page.locator('#f-address-1').fill('100 rue Rachel Est');
		await page.locator('#f-city').fill('Montréal');
		await page.locator('#f-postcode').fill('h2l1a1');
		await sendForm(page, button(page, 'details'));
		await expect(good(page)).toBeVisible();
		await axe(page, 'profile');

		await addMeal(page, language);
		await chooseTime(await openCart(page));
		await page.goto(language === 'en' ? '/en/checkout/' : '/commander/');
		await expect(page.locator('#email')).toHaveValue(email);
		await expect(page.locator('body')).toContainText('Tremblay');
		await expect(page.locator('.wc-block-components-checkout-place-order-button')).toBeEnabled();
		await send(page);
		const id = await arrived(page, language);

		await page.goto(account);
		await page.getByRole('link', { name: new RegExp(`${id}$`) }).click();
		const track = page.locator('[data-track]');
		await expect(track).toHaveAttribute('data-state', 'new');
		await axe(page, 'track');
		expect(move(id, 'new')).toBe('yes');
		await expect(track).toHaveAttribute('data-state', 'accepted', { timeout: 40_000 });
		await expect(track.locator('[data-track-cancel]')).toBeHidden();
		expect(move(id, 'accepted')).toBe('yes');
		await expect(track).toHaveAttribute('data-state', 'ready', { timeout: 40_000 });
		expect((await mailFor(id, email)).html).toContain('cle=');

		await page.goto(account);
		await axe(page, 'account');
		await page.goto(`${account}?vue=profil`);
		await expect(page.locator('#f-address-1'), 'A pickup order leaves the saved address alone').toHaveValue('100 rue Rachel Est');
		await page.goto(account);
		await sendForm(page, button(page, 'again').first());
		await expect(await openedCart(page)).toContainText(say[language].side);
		await page.goto(account);
		await page.locator('a[href*="action=logout"]').click();
		await page.goto(account);
		await expect(page.locator('#f-password')).toBeVisible();
	});

	test(`${language}: forgotten password, from the email to the new sign-in`, async ({ page }) => {
		const who = person('customer', `oubli-${language}`);
		await emptyMailbox(who.email);
		await page.goto(account);
		await page.locator('a[href*="vue=oubli"]').click();
		await page.locator('#f-name').fill(who.email);
		await sendForm(page, button(page, 'forgotten'));
		await expect(good(page)).toBeVisible();
		const mail = await mailFor(language === 'en' ? 'password' : 'mot de passe', who.email);
		const link = /href="([^"]*vue=nouveau[^"]*)"/.exec(mail.html)?.[1]?.replaceAll('&amp;', '&').replaceAll('&#038;', '&') ?? '';
		await page.goto(link);
		await expect(page.locator('html')).toHaveAttribute('lang', `${language}-CA`);
		await axe(page, 'new password');
		await expect(page.locator('.role-band'), 'The page says whose password it is').toContainText(who.email);
		await page.locator('#f-password').fill(password);
		await sendForm(page, button(page, 'new_password'));
		await expect(good(page)).toBeVisible();
		await page.goto(link);
		await expect(page.locator('.notice.is-problem')).toBeVisible();
		await page.context().clearCookies();
		await signIn(page, { email: who.email, password: who.password }, account);
		await expect(page.locator('[role=alert]')).toBeVisible();
		await signIn(page, { email: who.email, password }, account);
		await expect(page.locator('#f-password')).toHaveCount(0);
	});

	test(`${language}: manager signs in with the code from the email and stays in the same language`, async ({ page }) => {
		const who = person('rd_manager', `code-${language}`);
		wp('eval', `update_user_meta( get_user_by( 'email', '${who.email}' )->ID, '_two_factor_enabled_providers', array( 'Two_Factor_Email' ) ); update_user_meta( get_user_by( 'email', '${who.email}' )->ID, '_two_factor_provider', 'Two_Factor_Email' );`);
		await emptyMailbox(who.email);
		await signIn(page, who, account);
		await expect(page.locator('#authcode')).toBeVisible();
		await expect(page.locator('html')).toHaveAttribute('lang', `${language}-CA`);
		// WordPress makes this page without landmarks. Those two rules are advice, not part of WCAG.
		await axe(page, 'code page', ['landmark-one-main', 'region']);
		const mail = await mailFor(language === 'en' ? 'sign-in code' : 'code de connexion', who.email);
		await page.locator('#authcode').fill('00000000');
		await sendForm(page, page.locator('#loginform [type=submit]').first());
		await expect(page.locator('#login_error')).toBeVisible();
		await expect(page.locator('html'), 'A wrong code does not change the language').toHaveAttribute('lang', `${language}-CA`);
		// The add-on refuses every code for two seconds after a wrong one.
		await page.waitForTimeout(3000);
		await page.locator('#authcode').pressSequentially(/\b(\d{8})\b/.exec(mail.text)?.[1] ?? '');
		await page.waitForURL(language === 'en' ? '**/en/manage/' : '**/gestion/');
		await expect(page.locator('.panel-top')).toContainText(language === 'en' ? 'Manager' : 'Gérant');
	});

	test(`${language}: every part of the panel is clean for axe and fits phone and computer`, async ({ page }) => {
		test.setTimeout(300_000);
		await signIn(page, person('rd_owner'), account);
		const base = language === 'en' ? '/en/manage/' : '/gestion/';
		await expect(page).toHaveURL(base);
		const dish = wp('eval', 'echo \\RizDore\\Ordering\\Menu\\Dishes::by_code( "burger-croustillant" )->id();');
		for (const part of ['', 'orders/', 'dishes/', `dishes/?id=${dish}`, 'categories/', 'choices/', 'choices/?groupe=side', 'photos/', 'codes/', 'codes/?id=new', 'hours/', 'delivery/', 'restaurant/', 'texts/', 'reports/', 'customers/', 'team/', 'team/?id=new', 'activity/', 'help/']) {
			for (const width of [360, 1280]) {
				await page.setViewportSize({ width, height: 800 });
				await page.goto(base + part);
				await axe(page, `${part} ${String(width)}`);
				expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), part).toBe(true);
				if (part === 'orders/') {
					const state = await page.locator('.panel-tag').first().boundingBox();
					expect((state?.x ?? width) + (state?.width ?? 0), 'The state of an order is on the screen').toBeLessThanOrEqual(width);
				}
			}
			const words = await page.locator('body').innerText();
			expect(words, part).not.toMatch(language === 'fr' ? /\b(save|dishes|orders|opening hours|kitchen)\b/i : /\b(enregistrer|commandes|horaires|équipe|livraison)\b/i);
		}
	});
}

test('a guest finds the order with number and email, and cancels it', async ({ page }) => {
	const id = await orderMeal(page, 'fr', 'suivi.essai@example.com');
	await page.context().clearCookies();
	await page.goto('/suivi/');
	const [number, email] = [page.locator('#f-number'), page.locator('#f-email')];
	await number.fill(id);
	await email.fill('autre@example.com');
	await sendForm(page, button(page, 'find'));
	await expect(page.locator('[role=alert]')).toBeVisible();
	await email.fill('suivi.essai@example.com');
	await sendForm(page, button(page, 'find'));
	page.once('dialog', (dialog) => void dialog.accept());
	await sendForm(page, page.locator('[data-track-cancel] button'));
	await expect(page.locator('[data-track]')).toHaveAttribute('data-state', 'cancelled');
	expect(wp('eval', `echo wc_get_order( ${id} )->get_status();`)).toBe('cancelled');
	expect((await mailFor(id, 'suivi.essai@example.com')).subject).toContain('annulée');
});

test('staff: a new dish with a photo, sold out, a new price, deleted, and nothing beyond the own rights', async ({ page }) => {
	await signIn(page, person('rd_staff'));
	await expect(page).toHaveURL('/gestion/');
	await expect(page.locator('.panel-menu a')).toHaveCount(7);
	for (const closed of ['team', 'hours', 'reports', 'codes', 'customers', 'restaurant']) {
		expect((await page.goto(`/gestion/${closed}/`))?.status(), closed).toBe(403);
		await expect(page.locator('main form')).toHaveCount(0);
	}
	expect((await page.request.get('/wp-admin/', { maxRedirects: 0 })).status()).toBe(302);

	await page.goto('/gestion/dishes/?id=new');
	await page.locator('#f-picture').setInputFiles('../content/images/brochettes-poulet.webp');
	await expect(page.locator('[data-preview]')).toHaveAttribute('src', /^blob:/);
	await expect.poll(() => page.locator('[data-preview]').evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
	await page.locator('#f-name-fr').fill('Pizza au poulet');
	await page.locator('#f-name-en').fill('Chicken pizza');
	await page.locator('#f-price').fill('abc');
	await sendForm(page, page.locator('form:has(#f-price) [type=submit]'));
	await expect(page.locator('[role=alert]')).toBeVisible();
	await expect(page.locator('#f-name-fr')).toHaveValue('Pizza au poulet');
	await page.locator('#f-picture').setInputFiles('../content/images/brochettes-poulet.webp');
	await page.locator('#f-price').fill('15,49');
	await page.locator('input[name="allergens[]"][value=milk]').check();
	await sendForm(page, page.locator('form:has(#f-price) [type=submit]'));
	await expect(good(page)).toBeVisible();

	const card = page.locator('.dish', { has: page.getByRole('heading', { name: 'Pizza au poulet' }) });
	const line = page.locator('.panel-dishes li', { hasText: 'Pizza au poulet' });
	await page.goto('/menu/');
	await expect(card).toContainText('15,49');
	await card.locator('img').scrollIntoViewIfNeeded();
	await expect.poll(() => card.locator('img').evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
	await page.goto('/gestion/dishes/');
	await sendForm(page, line.locator('button').first());
	await page.goto('/menu/');
	await expect(card.locator('[data-add]')).toHaveCount(0);
	await page.goto('/gestion/dishes/');
	await line.locator('a').click();
	await page.locator('#f-price').fill('16,00');
	await page.locator('#f-sold-out').uncheck();
	await page.locator('[name=remove_picture]').check();
	await sendForm(page, page.locator('form:has(#f-price) [type=submit]'));
	await page.goto('/en/menu/');
	await expect(page.locator('.dish', { has: page.getByRole('heading', { name: 'Chicken pizza' }) })).toContainText('$16.00');
	await page.goto('/gestion/dishes/');
	await line.locator('a').click();
	page.once('dialog', (dialog) => void dialog.accept());
	await sendForm(page, page.locator('.button-danger'));
	await page.goto('/menu/');
	await expect(card).toHaveCount(0);
});

test('manager: a promo code that a customer uses, and a real refund on a test card', async ({ page, browser }) => {
	test.setTimeout(240_000);
	test.skip(!wp('eval', 'echo \\RizDore\\Ordering\\Payment\\Payments::stripe_ready() ? "yes" : "";'), 'No Stripe test keys');
	wp('eval', '$id = wc_get_coupon_id_by_code( "ESSAI10" ); if ( $id ) { wp_delete_post( $id, true ); }');
	const office = await (await browser.newContext()).newPage();
	await signIn(office, person('rd_manager'));
	await office.goto('/gestion/codes/?id=new');
	await office.locator('#f-code').fill('essai10');
	await office.locator('#f-value').fill('10');
	await sendForm(office, office.locator('form:has(#f-code) [type=submit]'));
	await expect(office.locator('main')).toContainText(/essai10/i);

	await addMeal(page, 'fr');
	const cart = await openCart(page);
	await chooseTime(cart, 3);
	await page.goto('/commander/');
	await fillCheckout(page, 'pickup', 'remise.essai@example.com');
	await page.locator('.wc-block-components-order-summary, .wp-block-woocommerce-checkout-order-summary-block').first().waitFor();
	const code = page.locator('.wc-block-components-totals-coupon__input input:visible, #wc-block-components-totals-coupon__input-0:visible, #wc-block-components-totals-coupon__input-coupon:visible').first();
	const opener = page.locator('.wc-block-components-totals-coupon button:visible, .wc-block-components-checkout-order-summary__title-open-close:visible').first();
	if (await opener.isVisible()) {
		await opener.click();
	}
	if (!(await code.isVisible())) {
		await page.locator('.wc-block-components-totals-coupon .wc-block-components-panel__button:visible').first().click();
	}
	await code.fill('ESSAI10');
	await page.locator('.wc-block-components-totals-coupon__button:visible').click();
	await expect(page.locator('.wc-block-components-totals-discount:visible').first()).toContainText('1,70');
	await fillCard(page, '4242424242424242');
	await send(page);
	const id = await arrived(page, 'fr');
	await expect(page.locator('body')).toContainText('17,58');

	await office.goto(`/gestion/orders/?id=${id}`);
	await office.locator('summary').last().click();
	await office.locator('#f-amount').fill('20,00');
	await sendForm(office, office.locator('form:has(#f-amount) [type=submit]'));
	await expect(office.locator('[role=alert]')).toBeVisible();
	await office.locator('details:has(#f-amount)').evaluate((details: HTMLDetailsElement) => (details.open = true));
	await office.locator('#f-amount').fill('5,00');
	await sendForm(office, office.locator('form:has(#f-amount) [type=submit]'));
	await expect(good(office)).toBeVisible();
	expect((await mailFor(id, 'remise.essai@example.com')).html).toContain('5,00');
	await office.locator('details:has(#f-reason)').evaluate((details: HTMLDetailsElement) => (details.open = true));
	await office.locator('#f-reason').selectOption('closing');
	await sendForm(office, office.locator('form:has(#f-reason) [type=submit]'));
	await expect(good(office)).toBeVisible();
	const real = wp('eval', `$o = wc_get_order( ${id} ); $c = WC_Stripe_API::retrieve( 'charges/' . $o->get_transaction_id() ); echo $o->get_status(), ' ', $c->amount, ' ', $c->amount_refunded;`);
	expect(real).toBe('refunded 1758 1758');
	await office.context().close();
});

test('owner invites a person, who chooses a password by email and gets the right place', async ({ page, browser }) => {
	forget('lina.essai@example.com');
	await emptyMailbox('lina.essai@example.com');
	await signIn(page, person('rd_owner'));
	await page.goto('/gestion/team/?id=new');
	await page.locator('#f-name').fill('Lina Essai');
	await page.locator('#f-email').fill('lina.essai@example.com');
	await page.locator('#f-role').selectOption('rd_staff');
	await sendForm(page, page.locator('form:has(#f-role) [type=submit]'));
	await expect(good(page)).toBeVisible();
	const link = /href="([^"]*vue=nouveau[^"]*)"/.exec((await mailFor('', 'lina.essai@example.com')).html)?.[1]?.replaceAll('&amp;', '&').replaceAll('&#038;', '&') ?? '';
	const other = await (await browser.newContext()).newPage();
	await other.goto(link);
	await other.locator('#f-password').fill(password);
	await sendForm(other, button(other, 'new_password'));
	await signIn(other, { email: 'lina.essai@example.com', password });
	await expect(other).toHaveURL('/gestion/');
	await expect(other.locator('.panel-top')).toContainText('Lina Essai');
	await page.goto('/gestion/team/');
	await page.getByRole('link', { name: 'Lina Essai' }).click();
	page.once('dialog', (dialog) => void dialog.accept());
	await sendForm(page, page.locator('.button-danger'));
	await other.goto('/gestion/');
	await expect(other.locator('#f-password')).toBeVisible();
	await other.context().close();
});

test('owner changes hours and the announcement, and visitors see it at once', async ({ page, browser }) => {
	await signIn(page, person('rd_owner'));
	const visitor = await (await browser.newContext()).newPage();
	try {
		await visitor.goto('/');
		await page.goto('/gestion/restaurant/');
		await page.locator('#f-announcement-fr').fill('Fermé le 1er janvier.');
		await page.locator('#f-announcement-en').fill('Closed on January 1.');
		await sendForm(page, page.locator('form:has(#f-announcement-fr) [type=submit]'));
		await expect(good(page)).toBeVisible();
		await visitor.goto('/');
		await expect(visitor.locator('body')).toContainText('Fermé le 1er janvier.');
		await visitor.goto('/en/menu/');
		await expect(visitor.locator('body')).toContainText('Closed on January 1.');
		await page.goto('/gestion/hours/');
		await page.locator('input[type=time]').nth(1).fill('20:30');
		await sendForm(page, page.locator('form:has(input[type=time]) [type=submit]'));
		await expect(good(page)).toBeVisible();
		await visitor.goto('/');
		await expect(visitor.locator('footer')).toContainText('20 h 30');
	} finally {
		wp('option', 'delete', 'rd_restaurant');
		wp('eval', '\\RizDore\\Ordering\\Http\\PageCache::clear();');
		await visitor.context().close();
	}
});

test('kitchen: later, refuse with a reason, and the customer sees both', async ({ page, browser }) => {
	const id = await orderMeal(page, 'fr', 'refus.essai@example.com', 5);
	await page.locator('a[href*="suivi"]').last().click();
	const cook = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
	await signIn(cook, person('rd_kitchen_worker'), '/compte/');
	await expect(cook).toHaveURL('/cuisine/');
	expect((await cook.goto('/gestion/dishes/'))?.url()).toContain('/cuisine/');
	await cook.locator('[data-start] button').click();
	const ticket = cook.locator(`[data-order="${id}"]`);
	await ticket.locator('[data-delay]').click();
	await expect(page.locator('[data-track-note]')).toContainText('10', { timeout: 40_000 });
	await ticket.locator('summary').first().click();
	await ticket.locator(`#reason-${id}`).selectOption('sold_out');
	await ticket.locator('[data-refuse]').click();
	await expect(page.locator('[data-track]')).toHaveAttribute('data-state', 'cancelled', { timeout: 40_000 });
	expect((await mailFor(id, 'refus.essai@example.com')).subject).toContain('annulée');
	await cook.context().close();
});

test('staff: a huge phone photo, an old page, a refused deletion, a copy and a dish that comes back', async ({ page }) => {
	await signIn(page, person('rd_staff'));
	await page.goto('/gestion/dishes/?id=new');
	const huge = await page.evaluate(() => {
		const canvas = document.createElement('canvas');
		[canvas.width, canvas.height] = [4600, 3400];
		const pen = canvas.getContext('2d');
		const noise = pen?.createImageData(4600, 3400);
		if (!pen || !noise) {
			return '';
		}
		for (let at = 0; at < noise.data.length; at++) {
			noise.data[at] = at % 4 === 3 ? 255 : Math.random() * 255;
		}
		pen.putImageData(noise, 0, 0);
		return canvas.toDataURL('image/jpeg', 1).split(',')[1] ?? '';
	});
	const photo = Buffer.from(huge, 'base64');
	expect(photo.length, 'More than the server takes').toBeGreaterThan(17_000_000);
	await page.locator('#f-picture').setInputFiles({ name: 'IMG_0001.jpg', mimeType: 'image/jpeg', buffer: photo });
	await expect.poll(() => page.locator('#f-picture').evaluate((field: HTMLInputElement) => field.files?.[0]?.size ?? 0), { timeout: 20_000 }).toBeLessThan(10_000_000);
	await page.locator('#f-name-fr').fill('Riz & essai');
	await page.locator('#f-name-en').fill('Rice & test');
	await page.locator('#f-price').fill('1499');
	const save = page.locator('form:has(#f-price) [type=submit]');
	await sendForm(page, save);
	await expect(page.locator('[role=alert]')).toContainText('14,99');
	await page.locator('#f-price').fill('14,99');
	// The page was open since yesterday: nothing is saved, nothing typed is lost.
	await page.locator('form:has(#f-price) input[name=_rd]').evaluate((field: HTMLInputElement) => (field.value = 'old'));
	await sendForm(page, save);
	await expect(page.locator('[role=alert]')).toBeVisible();
	await expect(page.locator('#f-name-fr')).toHaveValue('Riz & essai');
	await page.locator('#f-picture').setInputFiles({ name: 'IMG_0001.jpg', mimeType: 'image/jpeg', buffer: photo });
	await expect(save).toBeEnabled({ timeout: 20_000 });
	await sendForm(page, save);
	await expect(good(page)).toBeVisible();

	const line = page.locator('.panel-dishes li', { hasText: 'Riz & essai' }).first();
	await line.locator('a').click();
	await expect(page.locator('[data-preview]')).toHaveJSProperty('complete', true);
	await sendForm(page, button(page, 'copy'));
	await expect(page.locator('#f-name-fr')).toHaveValue('Riz & essai (copie)');
	await expect(page.locator('#f-hidden')).toBeChecked();
	page.once('dialog', (dialog) => void dialog.accept());
	await sendForm(page, page.locator('.button-danger'));
	await page.locator('details.panel-more summary').click();
	await sendForm(page, page.locator('details li', { hasText: 'Riz & essai (copie)' }).locator('button'));
	await expect(good(page)).toBeVisible();
	await expect(page.locator('#f-hidden')).toBeChecked();
	wp('eval', 'foreach ( \\RizDore\\Ordering\\Menu\\Dishes::every() as $d ) { if ( str_starts_with( $d->name( "fr" ), "Riz & essai" ) ) { wp_delete_post( $d->id(), true ); } }');

	await page.goto('/gestion/choices/?groupe=side');
	const ticked = () => page.locator('input[type=checkbox]:checked').evaluateAll((boxes) => boxes.map((box) => `${(box as HTMLInputElement).name}=${(box as HTMLInputElement).value}`));
	const before = await ticked();
	expect(before.length).toBeGreaterThan(3);
	page.once('dialog', (dialog) => void dialog.accept());
	await sendForm(page, page.locator('.button-danger'));
	await expect(page.locator('[role=alert]')).toBeVisible();
	expect(await ticked(), 'The refused deletion unticks no allergen').toEqual(before);
});

test('manager: holidays with the date fields, and a kitchen that closes after midnight', async ({ page }) => {
	const saved = wp('eval', 'echo base64_encode( wp_json_encode( get_option( "rd_settings", null ) ) );');
	try {
		await signIn(page, person('rd_manager'));
		await page.goto('/gestion/hours/');
		await page.locator('#f-holiday-from').fill('2030-12-24');
		await page.locator('#f-holiday-to').fill('2030-12-26');
		await page.locator('#f-hours-5-0-to').fill('01:30');
		await sendForm(page, page.locator('form:has(#f-holiday-from) [type=submit]'));
		await expect(good(page)).toBeVisible();
		await expect(page.locator('input[name="keep_days[]"]:checked')).toHaveCount(3);
		expect(await (await page.request.get('/')).text()).toContain('1\u00a0h\u00a030');
		await page.getByLabel('mercredi 25 décembre 2030').uncheck();
		await sendForm(page, page.locator('form:has(#f-holiday-from) [type=submit]'));
		await expect(page.locator('input[name="keep_days[]"]')).toHaveCount(2);
		await page.locator('#f-hours-5-0-to').fill('09:00');
		await sendForm(page, page.locator('form:has(#f-holiday-from) [type=submit]'));
		await expect(page.locator('[role=alert]')).toContainText('Vendredi');
	} finally {
		wp('eval', `$v = json_decode( base64_decode( '${saved}' ), true ); null === $v ? delete_option( 'rd_settings' ) : update_option( 'rd_settings', $v ); \\RizDore\\Ordering\\Slots\\Slots::apply_settings();`);
	}
});
