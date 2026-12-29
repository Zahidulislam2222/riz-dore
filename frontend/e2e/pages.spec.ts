import { AxeBuilder } from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { addMeal, chooseTime, clearLimits, openCart, say, wp } from './site.ts';

const pages = { fr: ['/', '/menu/', '/confidentialite/', '/plat/burger-croustillant/', '/cuisine/', '/introuvable'], en: ['/en/', '/en/menu/', '/en/privacy/', '/en/plat/burger-croustillant/', '/en/kitchen/', '/en/missing'] };
const honest = { fr: 'Projet indépendant', en: 'Independent project' };

async function axe(page: Page, name: string): Promise<void> {
	const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']).exclude('iframe').analyze();
	expect(result.violations.map((item) => `${name}: ${item.id} ${item.nodes.map((node) => node.target.join(' ')).join(' | ')}`)).toEqual([]);
}

for (const language of ['fr', 'en'] as const) {
	for (const width of [360, 1280]) {
		test(`${language} ${String(width)}: home has every promised part and stays inside the screen`, async ({ page }) => {
			await page.setViewportSize({ width, height: 740 });
			await page.goto(say[language].home);
			await expect(page.locator('h1')).toBeVisible();
			for (const part of ['.logo', '.hero-plate img', '.lead', '.hero [data-order]', '.hero .button-plain', '.top-info a[href^="tel:"]', '.offer-price']) {
				await expect(page.locator(part).first()).toBeVisible();
			}
			await expect(page.locator('.gallery img')).toHaveCount(5);
			await expect(page.locator('.why dt')).toHaveCount(4);
			expect(await page.locator('.find a[href*="maps/dir"]').getAttribute('href')).toContain('Parc%20La%20Fontaine');
			expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
		});
	}

	test(`${language}: every page is clean for axe, honest and in one language`, async ({ page }) => {
		for (const path of pages[language]) {
			await page.goto(path);
			await expect(page.locator('html')).toHaveAttribute('lang', `${language}-CA`);
			await expect(page.locator('body')).toContainText(honest[language]);
			await axe(page, path);
			const text = await page.locator('body').innerText();
			expect(text, path).not.toMatch(language === 'fr' ? /\b(your|order now|opening hours|see the menu|kitchen)\b/i : /\b(votre|commander|livraison|heures d|panier|plat|cuisine)\b/i);
		}
	});

	test(`${language}: dish, cart, guide and checkout are clean for axe`, async ({ page }) => {
		clearLimits();
		await page.goto(say[language].menu);
		await page.locator('[data-add][data-choices]').first().click();
		await page.waitForTimeout(500);
		await axe(page, 'dish');
		await addMeal(page, language);
		const cart = await openCart(page);
		await page.waitForTimeout(400);
		await axe(page, 'cart');
		await chooseTime(cart);
		await cart.locator('.close').click();
		await page.locator('[data-open-guide]').click();
		await page.waitForTimeout(400);
		await axe(page, 'guide');
		await page.goto(language === 'en' ? '/en/checkout/' : '/commander/');
		await expect(page.locator('#email')).toBeVisible();
		await expect(page.locator('[class*="skeleton"]')).toHaveCount(0, { timeout: 30_000 });
		await expect(page.locator('body')).toContainText(honest[language]);
		await axe(page, 'checkout');
	});
}

test('the menu is complete without scripts', async ({ browser }) => {
	const page = await (await browser.newContext({ javaScriptEnabled: false })).newPage();
	await page.goto('/menu/');
	await expect(page.locator('.category')).toHaveCount(8);
	await expect(page.locator('.dish')).toHaveCount(20);
	for (const card of await page.locator('.dish').all()) {
		await expect(card.locator('img')).toHaveAttribute('src', /\.webp/);
		await expect(card.locator('.price')).toContainText('$');
		await expect(card.locator('p').first()).not.toBeEmpty();
	}
});

test('nothing is asked from other companies before it is needed', async ({ page }) => {
	const others = new Set<string>();
	page.on('request', (request) => {
		const host = new URL(request.url()).host;
		if (host !== 'localhost:8101' && !request.url().startsWith('data:') && !request.url().startsWith('blob:')) {
			others.add(host);
		}
	});
	await page.goto('/');
	await page.goto('/menu/');
	await addMeal(page, 'fr');
	await openCart(page);
	await page.goto('/confidentialite/');
	expect([...others]).toEqual([]);
	await page.goto('/');
	await page.locator('[data-show-map]').click();
	await expect(page.locator('.map iframe')).toHaveAttribute('src', /^https:\/\/www\.openstreetmap\.org\//);
	await page.waitForTimeout(1500);
	expect([...others].every((host) => host.endsWith('openstreetmap.org'))).toBe(true);
});

test('the order button stays visible while scrolling and covers nothing at the end', async ({ page }) => {
	await page.goto('/');
	for (const part of [0.3, 0.7, 1]) {
		await page.evaluate((share) => window.scrollTo(0, document.body.scrollHeight * share), part);
		await expect(page.locator('.order-bar .button-order')).toBeInViewport();
	}
	const last = await page.locator('.bottom-grid > div').last().boundingBox();
	const bar = await page.locator('.order-bar').boundingBox();
	expect((last?.y ?? 0) + (last?.height ?? 0)).toBeLessThanOrEqual(bar?.y ?? 0);
});

test('language links lead to the same page', async ({ page }) => {
	await page.goto('/confidentialite/');
	await page.getByRole('link', { name: 'English' }).click();
	await expect(page).toHaveURL('/en/privacy/');
	await page.getByRole('link', { name: 'Français' }).click();
	await expect(page).toHaveURL('/confidentialite/');
});

test('staff pages and files stay closed to visitors', async ({ request }) => {
	for (const path of ['/wp-content/plugins/riz-dore-ordering/src/Plugin.php', '/wp-content/plugins/riz-dore-ordering/migrations/001-slots-and-orders.sql', '/xmlrpc.php', '/wp-json/wp/v2/users', '/wp-content/uploads/', '/wp-config.php', '/readme.html', '/.env', '/wp-admin/install.php']) {
		const answer = await request.get(path, { maxRedirects: 0 });
		expect(answer.status() >= 400 || (await answer.text()).trim() === '', `${path} ${String(answer.status())}`).toBe(true);
	}
	const head = (await request.get('/')).headers();
	expect(head['x-content-type-options']).toBe('nosniff');
	expect(head['content-security-policy']).toContain("frame-ancestors 'self'");
	expect(head['x-powered-by']).toBeUndefined();
	expect(wp('plugin', 'list', '--field=name').split('\n').sort()).toEqual(['advanced-cache.php', 'db-error.php', 'php-error.php', 'riz-dore-ordering', 'two-factor', 'woocommerce', 'woocommerce-gateway-stripe', 'woocommerce-paypal-payments']);
});
