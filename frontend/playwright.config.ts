import { defineConfig } from '@playwright/test';
import { setting } from './e2e/site.ts';

/** Needs the local site: docker compose up -d --wait */
export default defineConfig({
	testDir: 'e2e',
	outputDir: '../.local/e2e',
	workers: 1,
	timeout: 240_000,
	expect: { timeout: 12_000 },
	retries: 0,
	reporter: [['list']],
	globalSetup: './e2e/setup.ts',
	use: { baseURL: setting('SITE_URL'), trace: 'retain-on-failure', screenshot: 'only-on-failure', viewport: { width: 360, height: 740 }, hasTouch: true },
});
