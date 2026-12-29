type Child = Node | string | null | undefined | false;

/** Create an element. Text is always set as text, never as HTML. */
export function h<K extends keyof HTMLElementTagNameMap>(
	tag: K,
	attributes: Record<string, string | number | boolean | EventListener | undefined> = {},
	...children: Child[]
): HTMLElementTagNameMap[K] {
	const element = document.createElement(tag);
	for (const [name, value] of Object.entries(attributes)) {
		if (typeof value === 'function') {
			element.addEventListener(name.slice(2), value);
		} else if (value === true) {
			element.setAttribute(name, '');
		} else if (value !== false && value !== undefined) {
			element.setAttribute(name, String(value));
		}
	}
	element.append(...children.filter((child): child is Node | string => child !== null && child !== undefined && child !== false && child !== ''));
	return element;
}

/** Turn text with entities (from WooCommerce) into plain text. */
export function plain(html: string): string {
	return new DOMParser().parseFromString(html, 'text/html').body.textContent.trim();
}

export function toast(text: string): void {
	const place = document.querySelector<HTMLElement>('[data-toast]');
	if (place) {
		place.textContent = '';
		window.setTimeout(() => (place.textContent = text), 50);
		window.setTimeout(() => {
			if (place.textContent === text) {
				place.textContent = '';
			}
		}, 5000);
	}
}

/** Repeat a drawing without losing the keyboard focus. */
export function redraw(place: HTMLElement, content: Node[]): void {
	const active = document.activeElement;
	const key = active instanceof HTMLElement && place.contains(active) ? active.dataset['focus'] : undefined;
	place.replaceChildren(...content);
	if (key) {
		const next = place.querySelector<HTMLElement>(`[data-focus="${CSS.escape(key)}"]`) ?? place.querySelector<HTMLElement>('h2');
		next?.focus();
	}
}
