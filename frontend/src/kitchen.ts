import { page, pair, word } from './data.ts';
import { h } from './dom.ts';

type State = 'new' | 'accepted' | 'ready' | 'on_way' | 'completed' | 'cancelled';

interface Order {
	id: number;
	number: string;
	state: State;
	mode: 'pickup' | 'delivery';
	mode_label: string;
	due_label: string;
	items: { quantity: number; name: string; lines: { label: string; value: string }[] }[];
	customer: string;
	phone: string;
	address: string;
	customer_note: string;
	payment: string;
	collect: boolean;
	needs_call: boolean;
	email_failed: boolean;
	refund_failed: boolean;
	delay: number;
	billed: boolean;
	billing_ref: string;
}

const REASONS = ['sold_out', 'busy', 'closing', 'address', 'customer', 'other'];
const settings = page().kitchen ?? { poll_seconds: 10, offline_seconds: 30, timezone: 'UTC' };
const find = (selector: string) => document.querySelector<HTMLElement>(selector);
const known = new Set<number>();
let sound: AudioContext | undefined;
let lastAnswer = Date.now();
let first = true;
let shown = '';
let asking = false;

function ring(): void {
	if (!sound) {
		return;
	}
	for (let beat = 0; beat < 4; beat++) {
		const at = sound.currentTime + beat * 0.35;
		const tone = sound.createOscillator();
		const volume = sound.createGain();
		tone.type = 'square';
		tone.frequency.value = beat % 2 === 0 ? 880 : 1175;
		volume.gain.setValueAtTime(0.35, at);
		volume.gain.exponentialRampToValueAtTime(0.001, at + 0.3);
		tone.connect(volume).connect(sound.destination);
		tone.start(at);
		tone.stop(at + 0.32);
	}
	document.body.dataset['rings'] = String(Number(document.body.dataset['rings'] ?? 0) + 1);
}

function checkSound(): void {
	const button = find('[data-sound]');
	if (button) {
		button.hidden = first || sound?.state === 'running';
	}
}

async function startSound(): Promise<void> {
	sound ??= new AudioContext();
	await sound.resume().catch(() => undefined);
	sound.onstatechange = checkSound;
	checkSound();
}

/** The security code of a long shift runs out before the sign-in does. Take a new one without losing the screen. */
async function renew(): Promise<boolean> {
	const response = await fetch(window.location.href, { cache: 'no-store', signal: AbortSignal.timeout(8000) });
	const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
	const signedIn = fresh.querySelector('[data-board]') !== null;
	if (signedIn) {
		page().nonce = (JSON.parse(fresh.getElementById('rd-data')?.textContent ?? '{}') as { nonce?: string }).nonce;
	}
	const alarm = find('[data-signed-out]');
	if (alarm) {
		alarm.hidden = signedIn;
	}
	if (!signedIn) {
		ring();
	}
	return signedIn;
}

async function call(path: string, body?: object, again = true): Promise<void> {
	const response = await fetch(`${page().api}rd/v1/kitchen/${path}`, {
		method: body ? 'POST' : 'GET',
		headers: { 'X-WP-Nonce': page().nonce ?? '', ...(body ? { 'Content-Type': 'application/json' } : {}) },
		body: body ? JSON.stringify(body) : undefined,
		cache: 'no-store',
		signal: AbortSignal.timeout(8000),
	});
	if (response.status === 401 || response.status === 403) {
		if (again && (await renew())) {
			await call(path, body, false);
		}
		return;
	}
	if (!response.ok && response.status !== 409) {
		throw new Error(String(response.status));
	}
	lastAnswer = Date.now();
	const { orders } = (await response.json()) as { orders: Order[] };
	if (response.status === 409) {
		say(word('kitchen.taken'));
	}
	draw(orders);
}

function say(text: string): void {
	const place = find('[data-news]');
	if (place) {
		place.textContent = text;
	}
}

/** Print only this ticket. */
function print(event: Event): void {
	const ticket = event.currentTarget instanceof Element ? event.currentTarget.closest('.ticket') : null;
	ticket?.setAttribute('data-printing', '');
	document.body.classList.add('is-printing');
	window.print();
	document.body.classList.remove('is-printing');
	ticket?.removeAttribute('data-printing');
}

function card(order: Order): HTMLElement {
	const act = (path: string, body: object) => (event: Event) => {
		const button = event.currentTarget instanceof HTMLButtonElement ? event.currentTarget : null;
		if (button) {
			button.disabled = true;
		}
		call(path, body).catch(() => {
			if (button) {
				button.disabled = false;
			}
			checkConnection(true);
		});
	};
	const reference = h('input', { type: 'text', id: `ref-${order.id}`, maxlength: 64, value: order.billing_ref, 'data-reference': order.id });
	const reason = h('select', { id: `reason-${order.id}` }, ...REASONS.map((name) => h('option', { value: name }, word(`reason.${name}`))));
	const done = order.state === 'completed' || order.state === 'cancelled';
	return h(
		'article',
		{ class: `ticket is-${order.state} is-${order.mode}`, 'data-order': order.id, 'aria-label': order.number },
		order.state === 'cancelled' && h('p', { class: 'ticket-alarm' }, word('kitchen.state_cancelled')),
		order.refund_failed && h('p', { class: 'ticket-warning' }, word('kitchen.refund_failed')),
		order.state === 'on_way' && h('p', { class: 'ticket-note' }, word('kitchen.state_on_way')),
		order.needs_call && h('p', { class: 'ticket-alarm' }, word('kitchen.needs_call')),
		h('header', {}, h('strong', { class: 'ticket-due' }, order.due_label), h('span', { class: 'ticket-mode' }, order.mode_label), h('span', {}, `#${order.number}`)),
		h(
			'ul',
			{},
			...order.items.map((item) => h('li', {}, h('b', {}, `${item.quantity} × ${item.name}`), ...item.lines.map((line) => h('span', { class: line.label === word('kitchen.note') ? 'is-note' : '' }, pair(line.label, line.value))))),
		),
		order.customer_note !== '' && h('p', { class: 'ticket-note' }, order.customer_note),
		h('p', { class: order.collect ? 'ticket-collect' : '' }, order.payment),
		h('p', {}, order.customer, ' ', h('a', { href: `tel:${order.phone.replace(/[^\d+]/g, '')}` }, order.phone)),
		order.address !== '' && h('p', {}, order.address),
		order.email_failed && h('p', { class: 'ticket-warning' }, word('kitchen.email_failed')),
		!done && h('button', { type: 'button', class: 'kitchen-action', 'data-move': order.state, onclick: act(`orders/${order.id}/move`, { from: order.state }) }, word(order.state === 'ready' && order.mode === 'delivery' ? 'kitchen.do_ready_delivery' : `kitchen.do_${order.state}`)),
		!done &&
			h(
				'div',
				{ class: 'ticket-actions' },
				order.state !== 'on_way' && h('button', { type: 'button', 'data-delay': order.id, onclick: act(`orders/${order.id}/delay`, {}) }, word('kitchen.delay')),
				h('button', { type: 'button', onclick: print }, word('kitchen.print')),
			),
		order.state === 'new' &&
			h(
				'details',
				{ 'data-open': `refuse-${order.id}` },
				h('summary', {}, word('kitchen.refuse')),
				h('label', { for: `reason-${order.id}` }, word('kitchen.refuse_reason')),
				reason,
				h('button', { type: 'button', 'data-refuse': order.id, onclick: (event: Event) => act(`orders/${order.id}/refuse`, { reason: reason.value })(event) }, word('kitchen.refuse')),
			),
		order.billed
			? h('p', { class: 'ticket-billed' }, `✓ ${order.billing_ref ? pair(word('kitchen.billed'), order.billing_ref) : word('kitchen.billed')}`)
			: order.state !== 'cancelled' &&
					h(
						'details',
						{ 'data-open': `billing-${order.id}` },
						h('summary', {}, word('kitchen.billed')),
						h('label', { for: `ref-${order.id}` }, word('kitchen.billing_ref')),
						reference,
						h('button', { type: 'button', onclick: (event: Event) => act(`orders/${order.id}/billing`, { reference: reference.value })(event) }, word('kitchen.billing_save')),
					),
	);
}

function draw(orders: Order[]): void {
	const time = find('[data-updated]');
	if (time) {
		time.textContent = word('kitchen.updated', { time: new Date().toLocaleTimeString(page().language === 'en' ? 'en-CA' : 'fr-CA', { timeZone: settings.timezone, hour: 'numeric', minute: '2-digit', second: '2-digit' }) });
	}
	const fresh = orders.filter((order) => order.state === 'new' && !known.has(order.id));
	orders.forEach((order) => known.add(order.id));
	if (fresh.length > 0) {
		ring();
		say(pair(word('kitchen.state_new'), fresh.map((order) => order.number).join(', ')));
	}
	// Someone is typing a reference: do not redraw under their fingers.
	const typing = document.activeElement instanceof HTMLSelectElement || (document.activeElement instanceof HTMLInputElement && 'reference' in document.activeElement.dataset);
	const next = JSON.stringify(orders);
	if (next === shown || (typing && fresh.length === 0)) {
		return;
	}
	shown = next;
	const open = new Set([...document.querySelectorAll<HTMLDetailsElement>('details[data-open][open]')].map((item) => item.dataset['open']));
	const columns: Record<string, State[]> = { new: ['new'], accepted: ['accepted'], ready: ['ready', 'on_way'], done: ['completed', 'cancelled'] };
	for (const [name, states] of Object.entries(columns)) {
		const list = orders.filter((order) => states.includes(order.state));
		find(`[data-column="${name}"]`)?.replaceChildren(...(list.length > 0 ? list.map(card) : [h('p', { class: 'kitchen-empty' }, word('kitchen.empty'))]));
		const count = find(`[data-count="${name}"]`);
		if (count) {
			count.textContent = String(list.length);
		}
	}
	open.forEach((id) => document.querySelector(`details[data-open="${id}"]`)?.setAttribute('open', ''));
}

function checkConnection(force = false): void {
	const place = find('[data-offline]');
	if (place) {
		const lost = Date.now() - lastAnswer > settings.offline_seconds * 1000;
		place.hidden = !(lost || (force && !navigator.onLine));
	}
}

async function poll(): Promise<void> {
	if (!asking) {
		asking = true;
		await call('orders').catch(() => undefined);
		asking = false;
	}
	checkConnection();
}

find('[data-start] button')?.addEventListener('click', () => {
	first = false;
	find('[data-start]')?.remove();
	const board = find('[data-board]');
	if (board) {
		board.hidden = false;
	}
	void startSound().then(poll);
	window.setInterval(() => void poll(), settings.poll_seconds * 1000);
	window.setInterval(checkConnection, 2000);
	document.addEventListener('visibilitychange', () => void poll());
	if ('wakeLock' in navigator) {
		navigator.wakeLock.request('screen').catch(() => undefined);
	}
});
find('[data-sound]')?.addEventListener('click', () => void startSound());
// A tap before this point would do nothing, so the button starts inactive.
find('[data-start] button')?.removeAttribute('disabled');
