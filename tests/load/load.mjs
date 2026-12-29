// Many visitors at once. Usage: node tests/load/load.mjs [visitors] [seconds] [pause] [pages]
// pause: seconds a visitor reads before the next step. "pages": only open the menu.
// Each visitor opens the menu, adds a dish, reads the cart and asks for a time.
import { readFileSync } from 'node:fs';

const visitors = Number(process.argv[2] ?? 10);
const seconds = Number(process.argv[3] ?? 30);
const pause = Number(process.argv[4] ?? 0) * 1000;
const onlyPages = process.argv[5] === 'pages';
const rest = () => new Promise((done) => setTimeout(done, pause * (0.5 + Math.random())));
const site = process.env.SITE ?? /^SITE_URL=(.*)$/m.exec(readFileSync('.env', 'utf8'))[1].trim();
const times = {};
let errors = 0;

async function timed(name, path, options = {}, cookies = {}) {
	const start = performance.now();
	try {
		const response = await fetch(site + path, { ...options, headers: { ...options.headers, cookie: Object.entries(cookies).map(([key, value]) => `${key}=${value}`).join('; ') } });
		for (const line of response.headers.getSetCookie()) {
			const [pair] = line.split(';');
			cookies[pair.slice(0, pair.indexOf('='))] = pair.slice(pair.indexOf('=') + 1);
		}
		const text = await response.text();
		if (!response.ok) {
			errors++;
		}
		(times[name] ??= []).push(performance.now() - start);
		return { response, text };
	} catch {
		errors++;
		return null;
	}
}

const end = Date.now() + seconds * 1000;
const page = await (await fetch(`${site}/menu/`)).text();
const dish = Number(/data-add="(\d+)"(?![^>]*data-choices)/.exec(page)[1]);
await Promise.all(
	Array.from({ length: visitors }, async () => {
		await new Promise((done) => setTimeout(done, Math.random() * pause));
		while (Date.now() < end) {
			const cookies = {};
			await timed('menu page', '/menu/', {}, cookies);
			await rest();
			if (onlyPages) {
				continue;
			}
			const cart = await timed('read cart', '/wp-json/wc/store/v1/cart', {}, cookies);
			const headers = { 'Content-Type': 'application/json', Nonce: cart?.response.headers.get('nonce') ?? '' };
			await timed('add dish', '/wp-json/wc/store/v1/cart/add-item', { method: 'POST', headers, body: JSON.stringify({ id: dish, quantity: 1, rd: { choices: {}, note: '' } }) }, cookies);
			await rest();
			await timed('choose mode', '/wp-json/wc/store/v1/cart/extensions', { method: 'POST', headers, body: JSON.stringify({ namespace: 'riz-dore', data: { mode: 'pickup' } }) }, cookies);
		}
	}),
);
let total = 0;
for (const [name, list] of Object.entries(times)) {
	list.sort((a, b) => a - b);
	total += list.length;
	const at = (share) => Math.round(list[Math.min(list.length - 1, Math.floor(list.length * share))]);
	console.log(`${name.padEnd(12)} ${String(list.length).padStart(5)} requests, median ${at(0.5)} ms, 95% under ${at(0.95)} ms, slowest ${at(1)} ms`);
}
console.log(`${visitors} visitors, ${(total / seconds).toFixed(1)} requests per second, ${errors} errors`);
