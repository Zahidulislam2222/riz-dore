import { page, word } from './data.ts';
import { h } from './dom.ts';

interface Answer {
	status: string;
	answer: string;
	source: 'ai' | 'rules';
	dishes: { id: number; name: string; price: string }[];
	message?: string;
}

const waitMs = 30_000;
const dialog = document.querySelector<HTMLDialogElement>('#guide');
let asked: string[] = [];
let running: AbortController | undefined;

function build(): void {
	if (!dialog) {
		return;
	}
	const log = h('div', { class: 'guide-log', role: 'log', 'aria-live': 'polite', tabindex: 0, 'aria-label': word('guide.title') });
	const input = h('textarea', { id: 'guide-question', rows: 2, maxlength: 300, required: true });
	const send = h('button', { type: 'submit', class: 'button-order' }, word('guide.send'));
	const stop = h('button', { type: 'button', class: 'button-plain', hidden: true, onclick: () => running?.abort() }, word('guide.stop'));
	const examples = h(
		'div',
		{ class: 'guide-examples' },
		...[1, 2, 3].map((number) => h('button', { type: 'button', class: 'button-plain', onclick: () => void ask(word(`guide.example_${number}`)) }, word(`guide.example_${number}`))),
	);

	const ask = async (question: string): Promise<void> => {
		if (running || question.length < 2) {
			return;
		}
		examples.remove();
		const waiting = h('p', { class: 'guide-answer' }, word('guide.waiting'));
		log.append(h('p', { class: 'guide-question' }, question), waiting);
		waiting.scrollIntoView({ block: 'nearest' });
		input.value = '';
		send.hidden = true;
		stop.hidden = false;
		const control = new AbortController();
		running = control;
		const timer = window.setTimeout(() => control.abort(), waitMs);
		try {
			const response = await fetch(`${page().api}rd/v1/guide`, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ question, previous: asked.slice(-3) }),
				signal: control.signal,
			});
			const answer = (await response.json()) as Answer;
			if (!response.ok) {
				waiting.textContent = response.status === 429 && answer.message ? answer.message : word('guide.error', { phone: page().phone });
				return;
			}
			asked.push(question);
			waiting.replaceWith(
				h(
					'div',
					{ class: 'guide-answer' },
					h('p', {}, answer.answer),
					...answer.dishes.map((dish) =>
						h('button', { type: 'button', class: 'link', 'data-dish': dish.id, onclick: () => dialog.close() }, `${dish.name}, ${dish.price}`),
					),
					h('small', {}, word(`guide.source_${answer.source}`)),
				),
			);
		} catch {
			waiting.textContent = word('guide.error', { phone: page().phone });
		} finally {
			window.clearTimeout(timer);
			running = undefined;
			send.hidden = false;
			stop.hidden = true;
			if (dialog.open) {
				input.focus();
			}
		}
	};

	const form = h('form', { class: 'guide-form' }, h('label', { for: 'guide-question' }, word('guide.question')), input, h('div', { class: 'field-row' }, send, stop, h('button', { type: 'button', class: 'link', onclick: restart }, word('guide.restart'))));
	form.addEventListener('submit', (event) => {
		event.preventDefault();
		void ask(input.value.trim());
	});
	input.addEventListener('keydown', (event) => {
		if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
			event.preventDefault();
			form.requestSubmit();
		}
	});
	dialog.replaceChildren(
		h('div', { class: 'panel-head' }, h('h2', { id: 'guide-titre' }, word('guide.title')), h('button', { type: 'button', class: 'close', 'aria-label': word('guide.close'), onclick: () => dialog.close() }, '×')),
		h('div', { class: 'panel-body' }, h('p', {}, word('guide.intro', { phone: page().phone })), h('p', {}, h('small', {}, word('guide.privacy_note'))), examples, log),
		form,
	);
}

function restart(): void {
	running?.abort();
	asked = [];
	build();
	dialog?.querySelector('textarea')?.focus();
}

export function openGuide(): void {
	if (dialog) {
		if (dialog.childElementCount === 0) {
			build();
		}
		dialog.showModal();
		dialog.querySelector('textarea')?.focus();
	}
}
