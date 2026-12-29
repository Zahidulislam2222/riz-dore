/** Keeps the stages of an order up to date without a reload. */
interface View {
	state: string;
	title: string;
	when: string;
	note: string;
	can_cancel: boolean;
	steps: { label: string; at: string; done: boolean; now: boolean }[];
}

const EVERY = 20_000;
const FINISHED = ['completed', 'cancelled'];

export function followOrder(place: HTMLElement): void {
	const find = (name: string) => place.querySelector<HTMLElement>(`[data-track-${name}]`);
	const write = (name: string, text: string) => {
		const target = find(name);
		if (target && target.textContent !== text) {
			target.textContent = text;
		}
		if (target) {
			target.hidden = text === '';
		}
	};
	const show = (view: View) => {
		place.dataset['state'] = view.state;
		write('title', view.title);
		write('when', view.when);
		write('note', view.note);
		const cancel = find('cancel');
		if (cancel) {
			cancel.hidden = !view.can_cancel;
		}
		const list = find('steps');
		if (list) {
			list.hidden = view.state === 'waiting' || view.state === 'cancelled';
			view.steps.forEach((step, number) => {
				const line = list.children[number];
				line?.classList.toggle('is-done', step.done);
				line?.toggleAttribute('aria-current', step.now);
				if (step.now) {
					line?.setAttribute('aria-current', 'step');
				}
				const time = line?.querySelector('small');
				if (time) {
					time.textContent = step.at;
				}
			});
		}
	};
	const ask = async () => {
		const address = place.dataset['track'];
		if (address && !document.hidden && !FINISHED.includes(place.dataset['state'] ?? '')) {
			const response = await fetch(address, { cache: 'no-store', signal: AbortSignal.timeout(8000) });
			if (response.ok) {
				show((await response.json()) as View);
			}
		}
	};
	const quietly = () => void ask().catch(() => undefined);
	window.setInterval(quietly, EVERY);
	document.addEventListener('visibilitychange', quietly);
}
