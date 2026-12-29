import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

export type Language = 'fr' | 'en';

/** Addresses and words that differ between the languages. */
export const say = {
	fr: { home: '/', menu: '/menu/', dish: 'Riz doré au poulet braisé', simple: 'Limonade au gingembre', side: 'Plantains dorés', spice: 'Doux', paid: 'Payée en ligne', thanks: 'Merci, c’est noté.', subject: 'confirmation de votre commande', total: '19,53', pay: { pickup: 'Payer au comptoir', delivery: 'Payer comptant à la livraison' } },
	en: { home: '/en/', menu: '/en/menu/', dish: 'Golden rice with braised chicken', simple: 'Ginger lemonade', side: 'Golden plantains', spice: 'Mild', paid: 'Paid online', thanks: 'Thank you, we have it.', subject: 'confirmation of your order', total: '19.53', pay: { pickup: 'Pay at pickup', delivery: 'Cash on delivery' } },
} as const;

/** One value from the local .env file. */
export const setting = (name: string): string => new RegExp(`^${name}=(.*)$`, 'm').exec(readFileSync('../.env', 'utf8'))?.[1]?.trim() ?? '';

/** Run a WordPress command in the local containers. */
export function wp(...command: string[]): string {
	return execFileSync('docker', ['compose', 'exec', '-T', '-u', '33:33', 'jobs', 'wp', '--path=/usr/src/wordpress', ...command], { cwd: '..', encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
}

export const setClock = (seconds: number): string => wp('option', 'update', 'rd_clock_offset', String(seconds));
export const clearLimits = (): string => wp('eval', 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}rd_rate" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}rd_slot_hold WHERE state = \'held\'" );');

export async function settled(place: Locator): Promise<void> {
	await expect(place).not.toHaveAttribute('aria-busy', 'true');
}

/** Add the braised chicken with a side and spice. */
export async function addMeal(page: Page, language: Language, quantity = 1): Promise<void> {
	await page.goto(say[language].menu);
	const card = page.locator('.dish', { has: page.getByRole('heading', { name: say[language].dish, exact: true }) });
	await card.locator('[data-add]').click();
	const dialog = page.locator('#plat');
	await dialog.getByLabel(say[language].side).check();
	await dialog.getByLabel(say[language].spice, { exact: true }).check();
	for (let count = 1; count < quantity; count++) {
		await dialog.locator('[data-step="1"]').click();
	}
	await dialog.locator('[type=submit]').click();
	await expect(dialog).toBeHidden();
}

export async function openCart(page: Page): Promise<Locator> {
	await page.locator('[data-open-cart]').click();
	const cart = page.locator('#panier');
	await expect(cart.locator('#panier-hour, .empty').first()).toBeVisible();
	await settled(cart);
	return cart;
}

export async function chooseTime(cart: Locator, index = 1): Promise<void> {
	const saved = cart.page().waitForResponse((response) => response.url().includes('cart/extensions') && response.ok());
	await cart.locator('#panier-hour').selectOption({ index });
	await saved;
	await settled(cart);
}

/** Fill the checkout form. */
export async function fillCheckout(page: Page, mode: 'pickup' | 'delivery', email = 'client.essai@example.com'): Promise<void> {
	await page.locator('#email').fill(email);
	await page.locator('[id$=-first_name]').first().fill('Alex');
	await page.locator('[id$=-last_name]').first().fill('Essai');
	if (mode === 'delivery') {
		await page.locator('[id$=-address_1]').first().fill('100 rue Rachel Est');
		await page.locator('[id$=-city]').first().fill('Montréal');
		await page.locator('[id$=-postcode]').first().fill('H2L 1A1');
	}
	await page.locator('[id$=-phone]').first().fill('514 555-0199');
}

/** Provider test cards only. */
export async function fillCard(page: Page, number: string): Promise<void> {
	await page.locator('input[value=stripe]').check();
	const frame = page.locator('.wc-block-components-radio-control-accordion-content iframe[src*="elements-inner"]').first().contentFrame();
	await frame.locator('[name=number]').fill(number, { timeout: 30_000 });
	await frame.locator('[name=expiry]').fill('12 / 34');
	await frame.locator('[name=cvc]').fill('123');
}

export async function send(page: Page): Promise<void> {
	await page.locator('.wc-block-components-checkout-place-order-button').click();
}

export async function arrived(page: Page, language: Language): Promise<string> {
	await expect(page.getByRole('heading', { name: say[language].thanks })).toBeVisible({ timeout: 45_000 });
	const id = /order-received\/(\d+)/.exec(page.url())?.[1];
	expect(id).toBeTruthy();
	return id ?? '';
}

interface Mail {
	ID: string;
	Subject: string;
	To: { Address: string }[];
}

/** Wait until the background job has sent the email of an order. */
export async function mailFor(order: string, to: string): Promise<{ subject: string; html: string }> {
	wp('eval', 'do_action( "rd_minute" );');
	const list = (await (await fetch(`${setting('MAILBOX_URL')}/api/v1/messages?limit=50`)).json()) as { messages: Mail[] };
	const mail = list.messages.find((item) => item.Subject.includes(order) && item.To[0]?.Address === to);
	expect(mail, `Email for order ${order}`).toBeTruthy();
	const body = (await (await fetch(`${setting('MAILBOX_URL')}/api/v1/message/${mail?.ID ?? ''}`)).json()) as { HTML: string };
	return { subject: mail?.Subject ?? '', html: body.HTML.replaceAll('&nbsp;', ' ').replaceAll('\u00a0', ' ') };
}
