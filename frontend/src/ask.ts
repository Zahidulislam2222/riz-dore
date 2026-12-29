/** Buttons that change something for good ask first. */
export function startQuestions(): void {
	document.addEventListener('submit', (event) => {
		const question = event.submitter?.dataset['ask'];
		if (question && !window.confirm(question)) {
			event.preventDefault();
		}
	});
}
