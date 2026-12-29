/** Quick check for a helpful message. The server decides. */
export function looksLikePostcode(text: string): boolean {
	return /^[a-z]\d[a-z][\s-]?(\d[a-z]\d)?$/i.test(text.trim());
}
