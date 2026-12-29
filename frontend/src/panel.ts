import { startQuestions } from './ask.ts';

startQuestions();

// On a phone the menu starts closed, so the page itself comes first.
const menu = document.querySelector<HTMLDetailsElement>('[data-panel-menu]');
const wide = window.matchMedia('(min-width: 56rem)');
const fold = () => {
	if (menu) {
		menu.open = wide.matches;
	}
};
fold();
wide.addEventListener('change', fold);

// A phone photo is made smaller before it is sent: faster, and never too large for the server.
const LONGEST_SIDE = 2400;
const SMALL_ENOUGH = 2_000_000;
const smaller = async (file: File): Promise<File> => {
	if (file.size <= SMALL_ENOUGH) {
		return file;
	}
	try {
		const picture = await createImageBitmap(file);
		const scale = Math.min(1, LONGEST_SIDE / Math.max(picture.width, picture.height));
		const canvas = document.createElement('canvas');
		canvas.width = Math.round(picture.width * scale);
		canvas.height = Math.round(picture.height * scale);
		canvas.getContext('2d')?.drawImage(picture, 0, 0, canvas.width, canvas.height);
		picture.close();
		// Only JPEG has no transparent parts to lose.
		const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/png';
		const data = await new Promise<Blob | null>((done) => canvas.toBlob(done, type, 0.9));
		return data && data.size < file.size ? new File([data], file.name, { type }) : file;
	} catch {
		// The browser cannot open it. The server gives the exact reason.
		return file;
	}
};

document.querySelectorAll<HTMLImageElement>('[data-preview]').forEach((picture) => {
	const field = document.getElementById(picture.dataset['preview'] ?? '');
	if (!(field instanceof HTMLInputElement)) {
		return;
	}
	field.addEventListener('change', () => {
		const file = field.files?.[0];
		const buttons = field.form?.querySelectorAll('button') ?? [];
		field.setCustomValidity('');
		if (!file) {
			buttons.forEach((button) => (button.disabled = false));
			return;
		}
		picture.src = URL.createObjectURL(file);
		picture.hidden = false;
		buttons.forEach((button) => (button.disabled = true));
		void smaller(file).then((ready) => {
			if (field.files?.[0] !== file) {
				// Another photo was chosen in the meantime.
				return;
			}
			if (ready !== file) {
				const list = new DataTransfer();
				list.items.add(ready);
				field.files = list.files;
			}
			if (ready.size > Number(field.dataset['most'])) {
				field.setCustomValidity(field.dataset['tooLarge'] ?? '');
				field.reportValidity();
			}
			buttons.forEach((button) => (button.disabled = false));
		});
	});
});

document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

// A second click must not send the same form twice.
document.addEventListener('submit', (event) => {
	const form = event.target;
	if (!event.defaultPrevented && form instanceof HTMLFormElement && form.method === 'post') {
		window.setTimeout(() => form.querySelectorAll('button').forEach((button) => (button.disabled = true)), 0);
	}
});
window.addEventListener('pageshow', () => document.querySelectorAll<HTMLButtonElement>('form button').forEach((button) => (button.disabled = false)));

// The message about the last change belongs to that change only.
if (new URLSearchParams(window.location.search).has('ok')) {
	const address = new URL(window.location.href);
	address.searchParams.delete('ok');
	window.history.replaceState(null, '', address);
}
