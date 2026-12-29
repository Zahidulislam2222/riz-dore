import { money, page, pair, word } from './data.ts';
import { h, plain, redraw } from './dom.ts';
import { fulfilmentPicker } from './fulfilment.ts';
import { onCart, readCart, setFulfilment, setQuantity, StoreError } from './store.ts';
import type { Cart, CartItem } from './store.ts';

const drawer = document.querySelector<HTMLDialogElement>('#panier');
let busy = false;
let message = '';
let showTimeProblem = false;

/** Run one change at a time and always end with the server's answer. */
async function run(work: () => Promise<unknown>): Promise<void> {
	if (busy) {
		return;
	}
	busy = true;
	message = '';
	drawer?.setAttribute('aria-busy', 'true');
	try {
		await work();
	} catch (problem) {
		message = problem instanceof StoreError ? problem.message : word('error.general', { phone: page().phone });
		await readCart().catch(() => drawFailure());
	} finally {
		busy = false;
		drawer?.removeAttribute('aria-busy');
	}
}

function line(item: CartItem): HTMLElement {
	const name = plain(item.name);
	const change = (quantity: number) => () => void run(() => setQuantity(item.key, quantity));
	return h(
		'li',
		{ class: 'cart-line' },
		item.images[0] ? h('img', { src: item.images[0].thumbnail, alt: '', width: 72, height: 72 }) : null,
		h(
			'div',
			{ class: 'cart-line-text' },
			h('strong', {}, name),
			...item.item_data.map((data) => h('small', {}, pair(plain(data.key ?? data.name ?? ''), plain(data.value)))),
			h(
				'div',
				{ class: 'stepper', role: 'group', 'aria-label': `${word('dish.quantity')}, ${name}` },
				h('button', { type: 'button', 'data-focus': `less-${item.key}`, 'aria-label': item.quantity > 1 ? word('dish.less') : word('cart.remove', { dish: name }), onclick: change(item.quantity - 1) }, '−'),
				h('output', {}, String(item.quantity)),
				h('button', { type: 'button', 'data-focus': `more-${item.key}`, 'aria-label': word('dish.more'), disabled: item.quantity >= item.quantity_limits.maximum, onclick: change(item.quantity + 1) }, '+'),
				h('button', { type: 'button', class: 'link', 'data-focus': `remove-${item.key}`, 'aria-label': word('cart.remove', { dish: name }), onclick: change(0) }, word('cart.remove', { dish: '' }).trim()),
			),
		),
		h('span', { class: 'price' }, money(Number(item.totals.line_subtotal))),
	);
}

function head(): HTMLElement {
	return h(
		'div',
		{ class: 'panel-head' },
		h('h2', { id: 'panier-titre', tabindex: '-1' }, word('cart.title')),
		h('button', { type: 'button', class: 'close', 'data-focus': 'close', 'aria-label': word('cart.close'), onclick: () => drawer?.close() }, '×'),
	);
}

function draw(cart: Cart): void {
	if (!drawer) {
		return;
	}
	if (cart.items.length === 0) {
		redraw(drawer, [head(), h('div', { class: 'panel-body' }, h('p', { class: 'empty' }, h('strong', {}, word('cart.empty_title')), word('cart.empty_text')), h('a', { class: 'button-order', href: page().menu }, word('cart.menu')))]);
		return;
	}
	const info = cart.extensions['riz-dore'];
	const blocking = info.problems.filter((item) => item.code !== 'no_slot');
	const delivery = info.mode === 'delivery' && cart.totals.total_shipping !== null;
	const row = (label: string, cents: string | null, strong = false) => h('div', { class: strong ? 'is-total' : '' }, h('dt', {}, label), h('dd', {}, money(Number(cents ?? 0))));
	redraw(drawer, [
		head(),
		h(
			'div',
			{ class: 'panel-body' },
			message ? h('p', { class: 'notice is-problem', role: 'alert' }, message) : null,
			...cart.errors.map((error) => h('p', { class: 'notice is-problem', role: 'alert' }, plain(error.message))),
			h('ul', { class: 'cart-lines' }, ...cart.items.map(line)),
			fulfilmentPicker(info, (values) => void run(() => setFulfilment(values)), 'panier'),
			showTimeProblem && info.slot === 0 ? h('p', { class: 'field-error', role: 'alert' }, info.problems.find((item) => item.code === 'no_slot')?.text) : null,
		),
		h(
			'div',
			{ class: 'panel-foot' },
			h(
				'dl',
				{ class: 'totals' },
				row(word('cart.subtotal'), cart.totals.total_items),
				delivery ? row(word('mode.delivery'), cart.totals.total_shipping) : null,
				row(word('cart.taxes'), cart.totals.total_tax),
				row(word('cart.total'), cart.totals.total_price, true),
			),
			h(
				'button',
				{
					type: 'button',
					class: 'button-order',
					'data-focus': 'checkout',
					'data-checkout': true,
					disabled: blocking.length > 0,
					onclick: () => {
						if (info.slot === 0) {
							showTimeProblem = true;
							draw(cart);
							drawer.querySelector<HTMLElement>('#panier-hour')?.focus();
							return;
						}
						window.location.assign(page().checkout);
					},
				},
				word('cart.checkout'),
			),
		),
	]);
}

function drawFailure(): void {
	if (drawer) {
		redraw(drawer, [head(), h('div', { class: 'panel-body' }, h('p', { class: 'notice is-problem', role: 'alert' }, message || word('error.network')))]);
	}
}

export function openCart(): void {
	if (!drawer) {
		return;
	}
	if (!drawer.open) {
		drawer.showModal();
	}
	if (drawer.childElementCount === 0) {
		redraw(drawer, [head(), h('div', { class: 'panel-body' }, h('p', { role: 'status' }, word('cart.loading')))]);
	}
	void run(readCart);
}

export function startDrawer(): void {
	onCart(draw);
	onCart((cart) => {
		const count = cart.items.reduce((sum, item) => sum + item.quantity, 0);
		const label = count === 1 ? word('cart.count_one') : word('cart.count_many', { count });
		document.querySelectorAll<HTMLElement>('[data-open-cart]').forEach((button) => (button.hidden = false));
		document.querySelectorAll<HTMLElement>('[data-cart-label]').forEach((place) => (place.textContent = count > 0 ? word('cart.see_count', { count }) : word('cart.see')));
		document.querySelectorAll<HTMLElement>('[data-order]').forEach((link) => {
			link.dataset['count'] = String(count);
			if (count > 0) {
				link.setAttribute('aria-label', `${link.textContent}, ${label}`);
			} else {
				link.removeAttribute('aria-label');
			}
		});
	});
	drawer?.addEventListener('click', (event) => {
		if (event.target === drawer) {
			drawer.close();
		}
	});
}
