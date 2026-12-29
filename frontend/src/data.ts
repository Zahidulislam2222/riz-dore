/** Settings and words the server put in the page. */
export interface PageData {
	language: 'fr' | 'en';
	api: string;
	checkout: string;
	menu: string;
	phone: string;
	words: Record<string, string>;
	nonce?: string;
	shopWords?: Record<string, string>;
	kitchen?: { poll_seconds: number; offline_seconds: number; timezone: string };
}

let data: PageData | undefined;

export function page(): PageData {
	data ??= JSON.parse(document.getElementById('rd-data')?.textContent ?? '{}') as PageData;
	return data;
}

/** One text in the language of the page. */
export function word(key: string, values: Record<string, string | number> = {}): string {
	let text = page().words[key] ?? '';
	for (const [name, value] of Object.entries(values)) {
		text = text.replaceAll(`{${name}}`, String(value));
	}
	return text;
}

/** "Label : value" in French, "Label: value" in English. */
export const pair = (label: string, value: string): string => `${label}${page().language === 'en' ? '' : '\u00a0'}: ${value}`;

/** Price text: 23,99 $ or $23.99. Must match Text::money in the plugin. */
export function money(cents: number, language: string = page().language): string {
	const amount = (Math.abs(cents) / 100).toFixed(2);
	const [whole = '0', part = '00'] = amount.split('.');
	const sign = cents < 0 ? '-' : '';
	return language === 'en'
		? `${sign}$${whole.replace(/\B(?=(\d{3})+$)/g, ',')}.${part}`
		: `${sign}${whole.replace(/\B(?=(\d{3})+$)/g, '\u00a0')},${part}\u00a0$`;
}
