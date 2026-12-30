// Builds scripts and styles into the theme. Usage: npm run build
import { build } from 'esbuild';
import { readFile, rm } from 'node:fs/promises';
import { gzipSync } from 'node:zlib';

const out = '../wp-content/themes/riz-dore/assets/built';
const limitKb = 60;
const tokens = JSON.parse(await readFile('tokens.json', 'utf8'));
const variables = Object.entries(tokens)
	.flatMap(([group, values]) => Object.entries(values).map(([name, value]) => `--${group}-${name}:${value};`))
	.join('');

const tokenPlugin = {
	name: 'tokens',
	setup(pluginBuild) {
		pluginBuild.onResolve({ filter: /^tokens$/ }, () => ({ path: 'tokens', namespace: 'tokens' }));
		pluginBuild.onLoad({ filter: /.*/, namespace: 'tokens' }, () => ({ contents: `:root{${variables}}`, loader: 'css' }));
	},
};

await rm(out, { recursive: true, force: true });
const shared = {
	bundle: true,
	minify: true,
	target: ['es2022', 'chrome109', 'safari16.4', 'firefox115'],
	outdir: out,
	metafile: true,
	logLevel: 'warning',
};
await build({ ...shared, entryPoints: ['src/main.ts', 'src/kitchen.ts', 'src/panel.ts'], format: 'esm', splitting: true, chunkNames: 'part-[hash]' });
await build({ ...shared, entryPoints: ['src/checkout.ts'], format: 'iife' });
await build({ ...shared, entryPoints: ['src/main.css', 'src/kitchen.css', 'src/panel.css', 'src/login.css'], plugins: [tokenPlugin], external: ['*.woff2'] });

const size = gzipSync(await readFile(`${out}/main.js`)).length / 1024;
console.log(`main.js ${size.toFixed(1)} KB gzip (limit ${limitKb})`);
if (size > limitKb) {
	process.exit(1);
}
