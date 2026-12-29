import { word } from './data.ts';
import { h } from './dom.ts';
import { looksLikePostcode } from './postcode.ts';
import type { Fulfilment } from './store.ts';

export type Change = Partial<Pick<Fulfilment, 'mode' | 'postcode' | 'slot'>>;

/** Pickup or delivery, postal code and time. Used in the cart and in the checkout. */
export function fulfilmentPicker(data: Fulfilment, change: (values: Change) => void, prefix: string): HTMLElement {
	const problem = (codes: string[]) => data.problems.filter((item) => codes.includes(item.code));
	const modes = h(
		'fieldset',
		{ class: 'modes' },
		h('legend', {}, word('mode.question')),
		...(['pickup', 'delivery'] as const).map((mode) =>
			h(
				'label',
				{ class: 'mode' },
				h('input', { type: 'radio', name: `${prefix}-mode`, value: mode, checked: data.mode === mode, 'data-focus': `${prefix}-${mode}`, onchange: () => change({ mode }) }),
				h('span', {}, word(`mode.${mode}`)),
			),
		),
	);
	const parts: HTMLElement[] = [modes];
	if (data.mode === 'delivery') {
		parts.push(postcodeField(data, change, prefix));
		for (const item of problem(['outside', 'minimum'])) {
			parts.push(
				h(
					'p',
					{ class: 'notice', role: 'status' },
					item.text,
					' ',
					item.code === 'outside' && h('button', { type: 'button', class: 'link', onclick: () => change({ mode: 'pickup' }) }, word('mode.switch_pickup')),
				),
			);
		}
	}
	for (const item of problem(['paused'])) {
		parts.push(h('p', { class: 'notice is-problem', role: 'status' }, item.text));
	}
	if (data.closed) {
		parts.push(h('p', { class: 'notice' }, data.closed));
	}
	parts.push(timeField(data, change, prefix));
	return h('div', { class: 'fulfilment' }, ...parts);
}

function postcodeField(data: Fulfilment, change: (values: Change) => void, prefix: string): HTMLElement {
	const error = h('p', { class: 'field-error', id: `${prefix}-postcode-error`, hidden: true }, word('mode.bad_postcode'));
	const input = h('input', {
		type: 'text',
		id: `${prefix}-postcode`,
		value: data.postcode,
		autocomplete: 'postal-code',
		autocapitalize: 'characters',
		maxlength: 7,
		'data-focus': `${prefix}-postcode`,
		'aria-describedby': `${prefix}-postcode-help ${prefix}-postcode-error`,
	});
	const check = () => {
		const valid = looksLikePostcode(input.value);
		error.hidden = valid;
		input.toggleAttribute('aria-invalid', !valid);
		if (valid) {
			change({ postcode: input.value.trim() });
		} else {
			input.focus();
		}
	};
	input.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') {
			event.preventDefault();
			check();
		}
	});
	return h(
		'div',
		{ class: 'field' },
		h('label', { for: `${prefix}-postcode` }, word('mode.postcode')),
		h('div', { class: 'field-row' }, input, h('button', { type: 'button', class: 'button-plain', onclick: check }, word('mode.check'))),
		h('small', { id: `${prefix}-postcode-help` }, data.zone || word('mode.postcode_help')),
		error,
	);
}

function timeField(data: Fulfilment, change: (values: Change) => void, prefix: string): HTMLElement {
	if (data.days.length === 0) {
		return h('p', { class: 'notice' }, word('time.none'));
	}
	const chosenDay = Math.max(
		0,
		data.days.findIndex((day) => day.slots.some((slot) => slot.id === data.slot)),
	);
	const hours = h('select', { id: `${prefix}-hour`, 'data-focus': `${prefix}-hour`, onchange: () => change({ slot: Number(hours.value) }) });
	const fill = (day: number) => {
		hours.replaceChildren(
			h('option', { value: 0 }, word('time.choose')),
			...(data.days[day]?.slots ?? []).map((slot) => h('option', { value: slot.id, selected: slot.id === data.slot }, slot.label)),
		);
	};
	fill(chosenDay);
	const days = h(
		'select',
		{ id: `${prefix}-day`, 'data-focus': `${prefix}-day`, onchange: () => fill(Number(days.value)) },
		...data.days.map((day, index) => h('option', { value: index, selected: index === chosenDay }, day.label)),
	);
	return h(
		'fieldset',
		{ class: 'times' },
		h('legend', {}, word('time.question')),
		h('div', { class: 'field' }, h('label', { for: `${prefix}-day` }, word('time.day')), days),
		h('div', { class: 'field' }, h('label', { for: `${prefix}-hour` }, word('time.hour')), hours),
	);
}
