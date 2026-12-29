import { clearLimits, setClock } from './site.ts';

/** The site believes it is Wednesday noon in Montréal, so results do not depend on the real hour. */
export default function setup(): void {
	const noon = new Date();
	noon.setUTCDate(noon.getUTCDate() + ((3 - noon.getUTCDay() + 7) % 7 || 7));
	noon.setUTCHours(17, 0, 0, 0);
	setClock(Math.round((noon.getTime() - Date.now()) / 1000));
	clearLimits();
}
