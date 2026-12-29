import { firstMissing, shownCents, toChoice } from './choices.ts';
import type { Group } from './choices.ts';
import { money, page, word } from './data.ts';
import { h, toast } from './dom.ts';
import { openCart } from './drawer.ts';
import { addDish, StoreError } from './store.ts';

const dialog = document.querySelector<HTMLDialogElement>('#plat');
const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
let pushed = false;

function readGroups(form: HTMLFormElement): Group[] {
	return [...form.querySelectorAll<HTMLFieldSetElement>('fieldset[data-group]')].map((set) => ({
		id: set.dataset['group'] ?? '',
		min: Number(set.dataset['min']),
		max: Number(set.dataset['max']),
		message: set.dataset['message'] ?? '',
		chosen: [...set.querySelectorAll<HTMLInputElement>('input:checked')].map((input) => ({ id: input.value, cents: Number(input.dataset['cents']) })),
	}));
}

/** Make a dish form work, in the dialog or on the dish page. */
export function startForm(form: HTMLFormElement, done: () => void): void {
	const actions = form.querySelector<HTMLElement>('[data-needs-script]');
	const quantity = form.querySelector<HTMLOutputElement>('[data-quantity]');
	const total = form.querySelector<HTMLElement>('[data-total]');
	const failure = form.querySelector<HTMLElement>('[data-form-error]');
	const submit = form.querySelector<HTMLButtonElement>('[type=submit]');
	if (!actions || !quantity || !total || !failure || !submit) {
		return;
	}
	actions.hidden = false;
	// Our own message names the missing choice, so the browser's bubble stays away.
	form.noValidate = true;
	const count = () => Number(quantity.value);
	const refresh = () => {
		const groups = readGroups(form);
		total.textContent = money(shownCents(Number(form.dataset['cents']), groups, count()));
		for (const group of groups) {
			const set = form.querySelector<HTMLFieldSetElement>(`fieldset[data-group="${CSS.escape(group.id)}"]`);
			const full = group.max > 1 && group.chosen.length >= group.max;
			set?.querySelectorAll<HTMLInputElement>('input[type=checkbox]:not(:checked)').forEach((input) => (input.disabled = full));
			if (group.chosen.length >= group.min) {
				set?.querySelector<HTMLElement>('[data-error]')?.setAttribute('hidden', '');
			}
		}
	};
	form.addEventListener('change', (event) => {
		const box = event.target;
		// "One at most, or none": another tick replaces the first.
		if (box instanceof HTMLInputElement && box.type === 'checkbox' && box.checked && box.closest<HTMLElement>('fieldset')?.dataset['max'] === '1') {
			box.closest('fieldset')?.querySelectorAll<HTMLInputElement>('input:checked').forEach((other) => (other.checked = other === box));
		}
		refresh();
	});
	form.querySelectorAll<HTMLButtonElement>('[data-step]').forEach((button) =>
		button.addEventListener('click', () => {
			quantity.value = String(Math.min(Number(quantity.dataset['max']), Math.max(1, count() + Number(button.dataset['step']))));
			refresh();
		}),
	);
	form.addEventListener('submit', (event) => {
		event.preventDefault();
		const groups = readGroups(form);
		const missing = firstMissing(groups);
		if (missing) {
			const set = form.querySelector<HTMLFieldSetElement>(`fieldset[data-group="${CSS.escape(missing.id)}"]`);
			const error = set?.querySelector<HTMLElement>('[data-error]');
			if (error) {
				error.textContent = missing.message;
				error.hidden = false;
				error.setAttribute('role', 'alert');
			}
			set?.querySelector('input')?.focus();
			return;
		}
		if (submit.getAttribute('aria-busy') === 'true') {
			return;
		}
		submit.setAttribute('aria-busy', 'true');
		failure.hidden = true;
		const note = form.elements.namedItem('note');
		addDish(Number(form.dataset['form']), count(), toChoice(groups, note instanceof HTMLTextAreaElement ? note.value : ''))
			.then(() => {
				toast(word('cart.added', { dish: form.dataset['name'] ?? '' }));
				done();
			})
			.catch((problem: unknown) => {
				failure.textContent = problem instanceof StoreError ? problem.message : word('error.general', { phone: page().phone });
				failure.hidden = false;
			})
			.finally(() => submit.removeAttribute('aria-busy'));
	});
	refresh();
}

/** The plate grows from its card into the dialog, or fades when motion is not wanted. */
function pop(from: Element | null | undefined): void {
	const plate = dialog?.querySelector<HTMLElement>('.detail-plate img');
	const length = Number.parseInt(getComputedStyle(document.documentElement).getPropertyValue('--time-pop'), 10) || 300;
	if (!plate || !dialog) {
		return;
	}
	if (calm.matches || !from) {
		dialog.animate([{ opacity: 0 }, { opacity: 1 }], { duration: length });
		return;
	}
	const start = from.getBoundingClientRect();
	const end = plate.getBoundingClientRect();
	dialog.querySelector('.dish-form')?.animate([{ opacity: 0 }, { opacity: 1 }], { duration: length, easing: 'ease-out' });
	plate.animate(
		[
			{ transform: `translate(${start.left + start.width / 2 - end.left - end.width / 2}px, ${start.top + start.height / 2 - end.top - end.height / 2}px) scale(${start.width / end.width})` },
			{ transform: 'none' },
		],
		{ duration: length, easing: 'cubic-bezier(.2,.8,.2,1)' },
	);
}

function openDish(id: string, from: Element | null | undefined): boolean {
	const template = document.querySelector<HTMLTemplateElement>(`#rd-dish-${CSS.escape(id)}`);
	if (!dialog || !template) {
		return false;
	}
	dialog.replaceChildren(h('button', { type: 'button', class: 'close', 'aria-label': word('dish.close'), onclick: () => dialog.close() }, '×'), template.content.cloneNode(true));
	dialog.showModal();
	dialog.scrollTop = 0;
	pop(from);
	history.pushState({ dish: id }, '');
	pushed = true;
	const form = dialog.querySelector<HTMLFormElement>('form');
	if (form) {
		startForm(form, () => dialog.close());
	}
	return true;
}

export function startDishes(): void {
	document.addEventListener('click', (event) => {
		const target = event.target instanceof Element ? event.target : null;
		const link = target?.closest<HTMLElement>('[data-dish]');
		const add = target?.closest<HTMLButtonElement>('[data-add]');
		const plate = target?.closest('.dish')?.querySelector('.dish-plate img');
		if (link && !(event instanceof MouseEvent && (event.ctrlKey || event.metaKey || event.shiftKey))) {
			if (openDish(link.dataset['dish'] ?? '', plate)) {
				event.preventDefault();
			}
		} else if (add) {
			if ('choices' in add.dataset) {
				openDish(add.dataset['add'] ?? '', plate);
				return;
			}
			if (add.getAttribute('aria-busy') === 'true') {
				return;
			}
			add.setAttribute('aria-busy', 'true');
			addDish(Number(add.dataset['add']), 1)
				.then(() => toast(word('cart.added', { dish: add.dataset['name'] ?? '' })))
				.catch((problem: unknown) => toast(problem instanceof StoreError ? problem.message : word('error.general', { phone: page().phone })))
				.finally(() => add.removeAttribute('aria-busy'));
		}
	});
	dialog?.addEventListener('click', (event) => {
		if (event.target === dialog) {
			dialog.close();
		}
	});
	dialog?.addEventListener('close', () => {
		if (pushed) {
			pushed = false;
			history.back();
		}
	});
	window.addEventListener('popstate', () => {
		pushed = false;
		if (dialog?.open) {
			dialog.close();
		}
	});
	document.querySelectorAll<HTMLFormElement>('.dish-page form[data-form]').forEach((form) => startForm(form, openCart));
}
