#!/usr/bin/env node
// The phone's pass of the layout harness: draws the markup the suites kept (dump.php) in headless Chrome at the two
// widths of a phone, 375 and 320px, and prints what phone.js finds.
//
//   node bin/ui/layout/phone.mjs --in <cases.json> [--only <substring>] [--list]
//
// Prints one JSON object: { drawn: <cases>, faults: { "<fault>": [ "<case> <window>", ... ] } }; with --list a line a
// fault, with its count and its first case, for a person. Exits 2 when it cannot draw. It asks the network for nothing
// (run.mjs, refuseNetwork). Playwright is WPCPM_PLAYWRIGHT, or the release script's copy under the home folder; the
// theme is WPCPM_THEME_DIR, as for run.mjs.
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { homedir, tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { DEFAULT_SURFACE, page } from './page.mjs';
import { refuseNetwork, reportCardLive } from './run.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const REPO = resolve(HERE, '../../..');
/** A phone's main area is its window less the 16px a side of the frame. */
const WINDOWS = [375, 320];
/** As many cases as one page holds and is still measured in a moment. */
const LOT = 30;

async function main() {
	const argv = process.argv.slice(2);
	const opt = n => { const i = argv.indexOf('--' + n); return i >= 0 ? argv[i + 1] || '' : ''; };
	const cases = Object.entries(JSON.parse(readFileSync(resolve(opt('in')), 'utf8')))
		.filter(([name]) => name.includes(opt('only')))
		.map(([name, c]) => ({ name, html: String(c.html), surface: String(c.surface || DEFAULT_SURFACE) }));
	const { chromium } = await import(pathToFileURL(process.env.WPCPM_PLAYWRIGHT || join(homedir(), 'Projects/wpcredits-release/a11y/node_modules/playwright-core/index.mjs')).href);
	const browser = await chromium.launch({ channel: 'chrome', headless: true, args: ['--allow-file-access-from-files'] });
	refuseNetwork(browser);
	const dir = mkdtempSync(join(tmpdir(), 'wpcpm-phone-'));
	const faults = {};
	const drawn = new Set();
	try {
		for (const win of WINDOWS) {
			for (const surface of [...new Set(cases.map(c => c.surface))]) {
				const list = cases.filter(c => c.surface === surface);
				for (let i = 0; i < list.length; i += LOT) {
					const file = join(dir, 'page.html');
					writeFileSync(file, page(list.slice(i, i + LOT), [win - 32], { surface, live: reportCardLive(surface) }));
					const tab = await browser.newPage({ viewport: { width: win, height: 1000 }, reducedMotion: 'reduce' });
					await tab.goto(pathToFileURL(file).href, { waitUntil: 'load' });
					await tab.evaluate(() => document.fonts.ready);
					await tab.addScriptTag({ content: readFileSync(join(HERE, 'phone.js'), 'utf8') });
					const found = await tab.evaluate(() => window.wpcpmPhone());
					// The parts' script after the page was read as the server prints it: it marks what goes on to the right.
					await tab.addScriptTag({ content: readFileSync(join(REPO, 'assets/js/parts.js'), 'utf8') });
					for (const r of [...found, ...await tab.evaluate(() => window.wpcpmMore())]) {
						drawn.add(r.name);
						for (const f of new Set(r.faults)) (faults[f] = faults[f] || []).push(`${r.name} ${win}`);
					}
					await tab.close();
				}
			}
		}
	} finally {
		await browser.close();
		rmSync(dir, { recursive: true, force: true });
	}
	if (argv.includes('--list')) {
		for (const [f, where] of Object.entries(faults).sort()) console.log(`${where.length}x ${f} [${where[0]}]`);
		console.log(`${drawn.size} cases, ${Object.keys(faults).length} faults`);
		return;
	}
	console.log(JSON.stringify({ drawn: drawn.size, faults }));
}

main().catch(e => { console.error(String((e && e.message) || e)); process.exit(2); });
