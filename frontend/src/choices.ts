import type { Choice } from './store.ts';

export interface Group {
	id: string;
	min: number;
	max: number;
	message: string;
	chosen: { id: string; cents: number }[];
}

/** First group that still needs an answer. */
export function firstMissing(groups: Group[]): Group | undefined {
	return groups.find((group) => group.chosen.length < group.min);
}

/** Price shown on the button. The server calculates the real one. */
export function shownCents(base: number, groups: Group[], quantity: number): number {
	return (base + groups.flatMap((group) => group.chosen).reduce((sum, option) => sum + option.cents, 0)) * quantity;
}

export function toChoice(groups: Group[], note: string): Choice {
	const choices: Choice['choices'] = {};
	for (const group of groups) {
		if (group.chosen.length > 0) {
			choices[group.id] = group.chosen.map((option) => option.id);
		}
	}
	return { choices, note: note.trim() };
}
