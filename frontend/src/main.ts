import { h } from './dom.ts';
import { startDishes } from './dish.ts';
import { openCart, startDrawer } from './drawer.ts';
import { currentCart, readCart } from './store.ts';

const shop = document.querySelector('#panier') !== null;

if (shop) {
	startDrawer();
	startDishes();
	// Show the cart button at once; the count follows when the server answers.
	document.querySelectorAll<HTMLElement>('[data-open-cart]').forEach((button) => {
		button.hidden = false;
		button.addEventListener('click', openCart);
	});
	readCart().catch(() => undefined);
	document.querySelectorAll<HTMLElement>('[data-order]').forEach((link) =>
		link.addEventListener('click', (event) => {
			if ((currentCart()?.items.length ?? 0) > 0) {
				event.preventDefault();
				openCart();
			}
		}),
	);
	document.querySelectorAll<HTMLElement>('[data-open-guide]').forEach((button) => {
		button.hidden = false;
		// The guide's code is loaded only when someone wants it.
		button.addEventListener('click', () => void import('./guide.ts').then((guide) => guide.openGuide()));
	});
}

document.querySelector('[data-show-map]')?.addEventListener('click', (event) => {
	const place = event.currentTarget instanceof Element ? event.currentTarget.closest<HTMLElement>('[data-map]') : null;
	const address = place?.dataset['map'];
	if (place && address?.startsWith('https://www.openstreetmap.org/')) {
		const frame = h('iframe', { src: address, title: place.dataset['title'], loading: 'lazy', referrerpolicy: 'strict-origin-when-cross-origin', tabindex: 0 });
		place.replaceChildren(frame);
		frame.focus();
	}
});
