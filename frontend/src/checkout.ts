import { page } from './data.ts';
import { fulfilmentPicker } from './fulfilment.ts';
import type { Change } from './fulfilment.ts';
import type { Fulfilment } from './store.ts';

interface BlockCart {
	extensions: { 'riz-dore'?: Fulfilment };
}

// WordPress and WooCommerce give these to the page.
interface Host {
	wc: {
		blocksCheckout: {
			registerCheckoutBlock(options: { metadata: object; component: unknown }): void;
			extensionCartUpdate(options: { namespace: string; data: Change }): Promise<unknown>;
		};
	};
	wp: {
		element: {
			createElement(type: string, props: object): unknown;
			useEffect(effect: () => void, watch: unknown[]): void;
			useRef<T>(value: T): { current: T };
		};
		hooks: { addFilter(hook: string, name: string, change: (words: string, ...original: (string | number)[]) => string): void };
		data: {
			useSelect<T>(read: (select: (store: string) => never) => T, watch: unknown[]): T;
			dispatch(store: string): { createErrorNotice(text: string, options: object): void };
		};
	};
}

const { wc, wp } = window as unknown as Host;
const better = page().shopWords ?? {};

wp.hooks.addFilter('i18n.gettext', 'riz-dore/words', (words, original) => better[String(original)] ?? words);
wp.hooks.addFilter('i18n.ngettext', 'riz-dore/words', (words, one, many, count) => better[String(count === 1 ? one : many)] ?? words);

/** Pickup or delivery and time, inside the WooCommerce checkout. */
function FulfilmentBlock(): unknown {
	const place = wp.element.useRef<HTMLDivElement | null>(null);
	const seenError = wp.element.useRef(false);
	const data = wp.data.useSelect((select) => {
		const store = select('wc/store/cart') as { getCartData(): BlockCart };
		return store.getCartData().extensions['riz-dore'];
	}, []);
	const failed = wp.data.useSelect((select) => {
		const store = select('wc/store/checkout') as { hasError(): boolean };
		return store.hasError();
	}, []);

	const change = (values: Change): void => {
		place.current?.setAttribute('aria-busy', 'true');
		wc.blocksCheckout
			.extensionCartUpdate({ namespace: 'riz-dore', data: values })
			.then(() => {
				if (values.mode) {
					// Pickup and delivery ask for different address fields, which are set when the page loads.
					window.location.reload();
				}
			})
			.catch((problem: unknown) => {
				const text = problem !== null && typeof problem === 'object' && 'message' in problem ? String(problem.message) : '';
				wp.data.dispatch('core/notices').createErrorNotice(text, { context: 'wc/checkout' });
			})
			.finally(() => place.current?.removeAttribute('aria-busy'));
	};

	wp.element.useEffect(() => {
		if (place.current && data) {
			const active = document.activeElement instanceof HTMLElement ? document.activeElement.dataset['focus'] : undefined;
			place.current.replaceChildren(fulfilmentPicker(data, change, 'commande'));
			if (active) {
				place.current.querySelector<HTMLElement>(`[data-focus="${CSS.escape(active)}"]`)?.focus();
			}
		}
	}, [JSON.stringify(data)]);

	wp.element.useEffect(() => {
		// After a refused order, ask the server again: the chosen time may be full now.
		if (failed && !seenError.current) {
			change({});
		}
		seenError.current = failed;
	}, [failed]);

	return wp.element.createElement('div', { ref: place, className: 'rd-fulfilment', 'data-language': page().language });
}

wc.blocksCheckout.registerCheckoutBlock({
	metadata: {
		name: 'riz-dore/fulfilment',
		parent: ['woocommerce/checkout-fields-block'],
		attributes: { lock: { type: 'object', default: { remove: true, move: true } } },
	},
	component: FulfilmentBlock,
});
