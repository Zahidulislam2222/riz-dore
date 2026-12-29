import { startQuestions } from './ask.ts';
import { h, toast } from './dom.ts';
import { startDishes } from './dish.ts';
import { word } from './data.ts';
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

startQuestions();

const tracked = document.querySelector<HTMLElement>('[data-track]');
if (tracked) {
	void import('./track.ts').then((track) => track.followOrder(tracked));
}

// "Order again" fills the cart on the server and comes back to the menu.
const filled = new URLSearchParams(window.location.search).get('panier');
if (shop && filled) {
	const address = new URL(window.location.href);
	address.searchParams.delete('panier');
	window.history.replaceState(null, '', address);
	readCart()
		.then(openCart)
		.then(() => (filled === 'incomplet' ? toast(word('cart.again_missing')) : undefined))
		.catch(() => undefined);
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
