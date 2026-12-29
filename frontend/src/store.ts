import { page, word } from './data.ts';
import { plain } from './dom.ts';

export interface Slot {
	id: number;
	label: string;
}

/** What the server says about pickup, delivery and time. */
export interface Fulfilment {
	mode: 'pickup' | 'delivery';
	modes: ('pickup' | 'delivery')[];
	postcode: string;
	days: { label: string; slots: Slot[] }[];
	slot: number;
	slot_label: string;
	zone: string;
	closed: string;
	problems: { code: string; text: string }[];
	item_count: number;
}

export interface CartItem {
	key: string;
	name: string;
	quantity: number;
	quantity_limits: { maximum: number };
	images: { thumbnail: string }[];
	item_data: { key?: string; name?: string; value: string }[];
	totals: { line_subtotal: string };
}

export interface Cart {
	items: CartItem[];
	totals: { total_items: string; total_shipping: string | null; total_tax: string; total_price: string };
	extensions: { 'riz-dore': Fulfilment };
	errors: { message: string }[];
}

export interface Choice {
	choices: Record<string, string[]>;
	note: string;
}

export class StoreError extends Error {}

const waitMs = 10_000;
let nonce = '';
let cart: Cart | undefined;
const listeners = new Set<(cart: Cart) => void>();

export function onCart(listener: (cart: Cart) => void): void {
	listeners.add(listener);
	if (cart) {
		listener(cart);
	}
}

export const currentCart = (): Cart | undefined => cart;

async function send(path: string, body?: unknown): Promise<Response> {
	const headers: Record<string, string> = { Accept: 'application/json' };
	if (body !== undefined) {
		headers['Content-Type'] = 'application/json';
		headers['Nonce'] = nonce;
	}
	const response = await fetch(`${page().api}wc/store/v1/${path}`, {
		method: body === undefined ? 'GET' : 'POST',
		headers,
		body: body === undefined ? undefined : JSON.stringify(body),
		credentials: 'same-origin',
		cache: 'no-store',
		signal: AbortSignal.timeout(waitMs),
	});
	nonce = response.headers.get('Nonce') ?? nonce;
	return response;
}

function keep(next: Cart): Cart {
	cart = next;
	for (const listener of listeners) {
		listener(next);
	}
	return next;
}

/** Read the cart. Reading is safe, so it is tried twice. */
export async function readCart(): Promise<Cart> {
	for (let attempt = 0; ; attempt++) {
		try {
			const response = await send('cart');
			if (response.ok) {
				return keep((await response.json()) as Cart);
			}
		} catch {
			// The network failed. The next line decides whether to try again.
		}
		if (attempt >= 1) {
			throw new StoreError(word('error.network'));
		}
	}
}

/** Change the cart. Never repeated by itself, except when only the security code was old. */
export async function changeCart(path: string, body: unknown): Promise<Cart> {
	if (nonce === '') {
		await readCart();
	}
	let response: Response;
	try {
		response = await send(path, body);
		if (response.status === 401 || response.status === 403) {
			await readCart();
			response = await send(path, body);
		}
	} catch (problem) {
		if (problem instanceof StoreError) {
			throw problem;
		}
		// The change may have arrived, so show the true cart.
		await readCart().catch(() => undefined);
		throw new StoreError(word('error.network'));
	}
	const answer = (await response.json().catch(() => ({}))) as Cart & { message?: string };
	if (!response.ok) {
		throw new StoreError(answer.message ? plain(answer.message) : word('error.general', { phone: page().phone }));
	}
	return keep(answer);
}

export const addDish = (id: number, quantity: number, choice?: Choice): Promise<Cart> => changeCart('cart/add-item', { id, quantity, rd: choice ?? { choices: {}, note: '' } });
export const setQuantity = (key: string, quantity: number): Promise<Cart> => (quantity > 0 ? changeCart('cart/update-item', { key, quantity }) : changeCart('cart/remove-item', { key }));
export const setFulfilment = (data: Partial<Pick<Fulfilment, 'mode' | 'postcode' | 'slot'>>): Promise<Cart> => changeCart('cart/extensions', { namespace: 'riz-dore', data });
