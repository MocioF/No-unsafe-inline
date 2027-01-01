/**
 * Browser tests: the pages built by build-pages.php are served with their CSP header and
 * checked in a headless browser (Playwright): Chromium by default, Firefox or WebKit (the
 * engine of Safari) with NUNIL_BROWSER.
 *
 * Usage: node tests/browser/run.cjs (see make browser-test).
 * Environment:
 *   NUNIL_BROWSER       chromium (default), firefox or webkit;
 *   NUNIL_BROWSER_PATH  executable of the browser: an installed Chrome or Chromium, or a build
 *                       of Playwright elsewhere (Firefox and WebKit work only with the builds
 *                       of Playwright, patched for its protocol);
 *   NUNIL_CHROME        as NUNIL_BROWSER_PATH, for Chromium only (kept for compatibility).
 * Exits with 1 if a check fails, 2 if the browser is not known or cannot be started.
 */
'use strict';

/* global nativeAppendChild, nativeInsertBefore, nativeSetAttribute -- defined in the page by no-unsafe-inline-fix-style.js */

const http = require('http');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const playwright = require('playwright');

const OUT = path.join(__dirname, 'out');
const STATIC = path.join(__dirname, 'static');
const JS = path.join(__dirname, '..', '..', 'includes', 'js');
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.gif': 'image/gif', '.html': 'text/html; charset=utf-8' };

function serve() {
	const server = http.createServer((req, res) => {
		const url = new URL(req.url, 'http://localhost');
		if (url.pathname.startsWith('/static/') || url.pathname.startsWith('/js/')) {
			const file = path.join(url.pathname.startsWith('/js/') ? JS : STATIC, path.basename(url.pathname));
			if (!fs.existsSync(file)) {
				res.writeHead(404);
				res.end();
				return;
			}
			res.writeHead(200, { 'Content-Type': TYPES[path.extname(file)] || 'application/octet-stream' });
			res.end(fs.readFileSync(file));
			return;
		}
		const name = path.basename(url.pathname, '.html');
		const html = path.join(OUT, name + '.html');
		if (!fs.existsSync(html)) {
			res.writeHead(404);
			res.end();
			return;
		}
		const headers = { 'Content-Type': TYPES['.html'] };
		const csp = fs.readFileSync(path.join(OUT, name + '.csp'), 'utf8').trim();
		const colon = csp.indexOf(':');
		if (colon > 0) {
			headers[csp.slice(0, colon)] = csp.slice(colon + 1).trim();
		}
		res.writeHead(200, headers);
		res.end(fs.readFileSync(html));
	});
	return new Promise((resolve) => server.listen(0, '127.0.0.1', () => resolve(server)));
}

// Defined before the scripts of the page (not subject to the CSP of the page).
function init() {
	window.L = [];
	window.V = [];
	window.log = function (x) { window.L.push(String(x)); };
	window.el = 'G-el';
	window.H = 'G-H';
	window.t = 'G-t';
	document.addEventListener('securitypolicyviolation', function (e) {
		window.V.push(e.violatedDirective + ' ' + (e.blockedURI || '') + ' ' + (e.sample || ''));
	});
}

const results = [];
function check(name, ok, detail) {
	results.push({ name, ok, detail });
	console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok ? '' : ' — ' + detail));
}

async function eventHandlers(browser, base, name) {
	console.log('\n' + name);
	const page = await browser.newPage();
	const errors = [];
	page.on('pageerror', (e) => errors.push(String(e)));
	await page.addInitScript(init);
	await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	await page.waitForTimeout(200);
	const log = async () => page.evaluate(() => window.L.slice());
	const count = (list, item) => list.filter((x) => x === item).length;

	let L = await log();
	check('body onload on window, this = window', count(L, 'body-load:true') === 1, JSON.stringify(L));
	check('link preload onload once', count(L, 'css-load') === 1, JSON.stringify(L));
	check('preloaded stylesheet applied', 'rgb(0, 128, 0)' === await page.evaluate(() => getComputedStyle(document.getElementById('styled')).color), 'color');
	check('script onload once', count(L, 'lib-load') === 1, JSON.stringify(L));
	check('img onload once', count(L, 'img-load') === 1, JSON.stringify(L));
	check('img onerror once', count(L, 'img-error') === 1, JSON.stringify(L));
	check('no data-nunil-evh left', 0 === await page.evaluate(() => document.querySelectorAll('[data-nunil-evh]').length), 'attributes');
	check('ids not added', 0 === await page.evaluate(() => document.querySelectorAll('[id^="nunil-"]').length), 'ids');
	check('handler in the event handler property', 'function' === await page.evaluate(() => typeof document.getElementById('cancel').onclick), 'onclick');
	check('this.onload = null removes the handler', null === await page.evaluate(() => document.querySelector('link[href="/static/style.css"]').onload), 'onload');

	await page.evaluate(() => { window.L = []; });
	await page.locator('#dup >> nth=1').click();
	L = await log();
	check('duplicated id: handler on its own element', JSON.stringify(L) === '["second"]', JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#q').press('x');
	L = await log();
	check('element scope: value = this.value', L[0] === 'value:' + await page.inputValue('#q'), JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#owner').click();
	L = await log();
	check('form owner scope: other = form.other', L[0] === 'owner:X:f1', JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#submit-f1').click();
	await page.waitForTimeout(200);
	L = await log();
	check('form scope in onsubmit and return false cancels', L[0] === 'email:a@b.c' && page.url().endsWith('/' + name + '.html'), JSON.stringify(L) + ' ' + page.url());

	await page.evaluate(() => { window.L = []; });
	await page.locator('#cancel').click();
	L = await log();
	check('return false cancels the click', L[0] === 'cancel' && !page.url().includes('#cancelled'), page.url());

	await page.evaluate(() => { window.L = []; });
	await page.locator('#event').click();
	L = await log();
	check('event parameter and this', L[0] === 'event:click:true', JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#doc-scope').click();
	L = await log();
	check('document scope: open = document.open', L[0] === 'open:true', JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#globals').click();
	L = await log();
	check('variables of the injected script not visible', L[0] === 'globals:G-el:G-H:G-t', JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#many').hover();
	await page.locator('#many').click();
	L = await log();
	check('more handlers on one element', L.includes('many-over') && L.includes('many-click'), JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#enter').hover();
	await page.mouse.down();
	await page.mouse.up();
	L = await log();
	check('onmouseenter and onpointerdown (1.4.0)', L.includes('enter:mouseenter') && L.includes('pointer:mouse'), JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#svg-rect').click();
	L = await log();
	check('handler on an SVG element', JSON.stringify(L) === '["svg:rect"]', JSON.stringify(L));

	await page.evaluate(() => { window.L = []; });
	await page.locator('#injected').click();
	L = await log();
	check('token already in the markup ignored, handler attached once', JSON.stringify(L) === '["injected"]', JSON.stringify(L));

	await page.evaluate(() => { window.L = []; setTimeout(function () { throw new Error('boom'); }); });
	await page.waitForTimeout(200);
	L = await log();
	check('body onerror on window with (message, source, …), true cancels', L.length === 1 && /^body-error:string:string:.*boom/.test(L[0]) && 0 === errors.length, JSON.stringify(L) + ' ' + JSON.stringify(errors));

	const V = await page.evaluate(() => window.V.slice());
	check('no CSP violations', V.length === 0, JSON.stringify(V));
	await page.close();
}

/**
 * Mutation XSS (pages/mutation-xss.html): images that are text in the page as written must not
 * be active elements (with onerror) in the page written by the plugin, with any parser.
 *
 * @param {object} browser - The browser.
 * @param {string} base - The address of the server.
 * @param {string} name - The page.
 */
async function mutationXss(browser, base, name) {
	const active = (page) => page.evaluate(() => Array.from(document.querySelectorAll('[data-vector][onerror]')).map((e) => e.getAttribute('data-vector')));
	const raw = await browser.newPage({ javaScriptEnabled: false });
	await raw.setContent(fs.readFileSync(path.join(__dirname, 'pages', 'mutation-xss.html'), 'utf8'));
	const inert = await active(raw);
	await raw.close();
	check(name + ': the vectors are inert in the page as written', 0 === inert.length, inert.join(', '));
	const page = await browser.newPage();
	await page.addInitScript(init);
	await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	await page.waitForTimeout(200);
	const written = await active(page);
	check(name + ': no vector active in the page written by the plugin', 0 === written.length, written.join(', '));
	check(name + ': the page written by the plugin is complete', null !== await page.$('#end'), 'no #end');
	const href = String(await page.getAttribute('#js-url', 'href'));
	check(name + ': a javascript: URL written percent-encoded is not taken for a divergence', /^javascript:/.test(href), href);
	const logged = await page.evaluate(() => window.L.slice());
	check(name + ': no vector run', 0 === logged.length, logged.join(', '));
	await page.close();
}

async function inlineStyles(browser, base, name) {
	console.log('\n' + name);
	const page = await browser.newPage();
	await page.addInitScript(init);
	await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	const style = (id, prop) => page.evaluate(([i, p]) => getComputedStyle(document.getElementById(i))[p], [id, prop]);

	check('inline style wins over an id selector of the theme', 'rgb(0, 0, 255)' === await style('themed', 'color'), await style('themed', 'color'));
	check('!important inline style wins over !important of the theme', 'rgb(0, 0, 255)' === await style('important', 'color'), await style('important', 'color'));
	check('same style on two elements', '700' === await style('same-1', 'fontWeight') && '700' === await style('same-2', 'fontWeight'), 'font-weight');
	check('own class kept, nunil-fly- class removed', 'kept' === await page.evaluate(() => document.getElementById('same-2').className), await page.evaluate(() => document.getElementById('same-2').className));
	check('no data-nunil-ils left', 0 === await page.evaluate(() => document.querySelectorAll('[data-nunil-ils]').length), 'attributes');
	check('no nunil-fly- class left', 0 === await page.evaluate(() => document.querySelectorAll('[class*="nunil-fly-"]').length), 'classes');
	check('scripts read the inline style', 'none' === await page.evaluate(() => document.getElementById('hidden').style.display), 'style.display');
	await page.evaluate(() => { document.getElementById('hidden').style.display = ''; });
	check('scripts change the inline style', 'block' === await style('hidden', 'display'), await style('hidden', 'display'));
	check('script that ran before keeps its change', 'rgb(0, 128, 0)' === await style('pre', 'color') && '10px' === await style('pre', 'width'), await style('pre', 'color') + ' ' + await style('pre', 'width'));
	check('</style> in a style does not close the injected stylesheet', null === await page.evaluate(() => document.getElementById('broken')), 'element created');
	const V = await page.evaluate(() => window.V.slice());
	check('no CSP violations', V.length === 0, JSON.stringify(V));
	await page.close();

	// Before the injected script runs (here: never), the rules of the injected stylesheet apply.
	const context = await browser.newContext({ javaScriptEnabled: false });
	const nojs = await context.newPage();
	await nojs.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	const nojsStyle = (id, prop) => nojs.evaluate(([i, p]) => getComputedStyle(document.getElementById(i))[p], [id, prop]);
	check('first rendering: styles applied by the injected stylesheet', '700' === await nojsStyle('same-2', 'fontWeight') && 'none' === await nojsStyle('hidden', 'display'), 'without JavaScript');
	await context.close();
}

async function fixStyle(browser, base, name) {
	console.log('\n' + name);
	const page = await browser.newPage();
	const errors = [];
	page.on('pageerror', (e) => errors.push(String(e)));
	await page.addInitScript(init);
	await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	check('fix-style.js without a <style> before it: no errors', 0 === errors.length, JSON.stringify(errors));
	check('appendChild() and insertBefore() replaced', await page.evaluate(() => typeof nativeInsertBefore === 'function' && Element.prototype.appendChild !== nativeAppendChild && Element.prototype.insertBefore !== nativeInsertBefore), 'overrides');
	const color = (id) => page.evaluate((i) => getComputedStyle(document.getElementById(i)).color, id);
	// The <style> receives the nonce of the page from appendChild() (nonce mode).
	await page.evaluate(() => {
		const s = document.createElement('style');
		s.textContent = '#target { color: rgb(0, 128, 0); }';
		document.head.appendChild(s);
	});
	check('<style> added with appendChild() applied', 'rgb(0, 128, 0)' === await color('target'), await color('target'));
	const computed = (id, prop) => page.evaluate(([i, p]) => getComputedStyle(document.getElementById(i))[p], [id, prop]);
	await page.evaluate(() => { document.getElementById('box').insertAdjacentHTML('beforeend', '<style>#box { color: rgb(0, 0, 255); }</style>'); });
	check('<style> without attributes added with insertAdjacentHTML() applied', 'rgb(0, 0, 255)' === await color('box'), await color('box'));
	await page.evaluate(() => { document.getElementById('target').setAttribute('style', 'width: 7px; background-image: url("/static/pixel.gif?a;b")'); });
	check('setAttribute(\'style\') applied, also with ; in a URL', '7px' === await computed('target', 'width') && (await computed('target', 'backgroundImage')).includes('pixel.gif?a;b'), await computed('target', 'width') + ' ' + await computed('target', 'backgroundImage'));
	await page.evaluate(() => {
		const d = document.createElement('div');
		d.id = 'appended';
		nativeSetAttribute.call(d, 'data-nunil-style', 'width: 9px');
		document.body.appendChild(d);
	});
	check('data-nunil-style of an element added with appendChild() applied', '9px' === await computed('appended', 'width') && null === await page.evaluate(() => document.getElementById('appended').getAttribute('data-nunil-style')), await computed('appended', 'width'));
	await page.evaluate(() => { document.getElementById('html').innerHTML = '<span id="inner" data-nunil-style="display: block; width: 11px"></span><span id="other" data-style="width: 15px"></span>'; });
	check('data-nunil-style in HTML set with innerHTML applied (jQuery htmlPrefilter)', '11px' === await computed('inner', 'width'), await computed('inner', 'width'));
	check('data-nunil-style in the HTML of the page not applied (injection)', '13px' !== await computed('injected', 'width'), await computed('injected', 'width'));
	check('data-style of others left as it is', 'width: 15px' === await page.evaluate(() => document.getElementById('other').getAttribute('data-style')) && '' === await page.evaluate(() => document.getElementById('other').style.cssText), 'data-style');
	await page.evaluate(() => { document.getElementById('html').innerHTML = '<span id="attr" style="display: block; width: 13px"></span>'; });
	await page.waitForTimeout(100);
	check('style attribute in HTML set with innerHTML applied', '13px' === await computed('attr', 'width'), await computed('attr', 'width'));
	await page.evaluate(() => { document.getElementById('html').innerHTML = '<script type="text/plain">x</script><b id="after">ok</b>'; });
	check('<script> in HTML set with innerHTML kept (SRI: no [object Promise])', await page.evaluate(() => null !== document.querySelector('#html script[type="text/plain"]') && null !== document.getElementById('after') && !document.getElementById('html').innerHTML.includes('[object Promise]')), await page.evaluate(() => document.getElementById('html').innerHTML));
	// Only the <style> not whitelisted of the page is blocked, as on a site during the capture.
	const V = await page.evaluate(() => window.V.slice());
	check('only the <style> not whitelisted is blocked', V.length === 1 && V[0].startsWith('style-src'), JSON.stringify(V));
	await page.close();

	// With SRI (integrity on the <script> of fix-style.js), a script added with appendChild() is
	// requested once and receives no integrity. Until 1.4.0 nunilRemoteDigest() downloaded it again
	// and set the hash after the insertion, when the browser had already started the request.
	const sri = await browser.newPage();
	const js = fs.readFileSync(path.join(JS, 'no-unsafe-inline-fix-style.js'));
	const integrity = 'sha256-' + crypto.createHash('sha256').update(js).digest('base64');
	await sri.route('**/' + name + '.html', async (route) => {
		const response = await route.fetch();
		const body = (await response.text()).replace(' src="/js/no-unsafe-inline-fix-style.js"', ' integrity="' + integrity + '" src="/js/no-unsafe-inline-fix-style.js"');
		await route.fulfill({ response, body });
	});
	let libRequests = 0;
	sri.on('request', (request) => { if (request.url().includes('/static/lib.js')) { libRequests++; } });
	await sri.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	const sriActive = await sri.evaluate(() => null !== document.querySelector('script[integrity][src*="fix-style"]') && typeof nativeAppendChild === 'function');
	await sri.evaluate(() => {
		const s = document.createElement('script');
		s.id = 'added-lib';
		s.src = '/static/lib.js';
		document.head.appendChild(s);
	});
	await sri.waitForTimeout(300);
	const added = await sri.evaluate(() => document.getElementById('added-lib').getAttribute('integrity'));
	check('SRI: script added with appendChild() requested once, no integrity set afterwards', sriActive && 1 === libRequests && null === added, 'fix-style.js with integrity: ' + sriActive + ', requests: ' + libRequests + ', integrity: ' + added);
	await sri.close();
}

async function fixStyleHash(browser, base, name) {
	console.log('\n' + name);
	const page = await browser.newPage();
	const errors = [];
	page.on('pageerror', (e) => errors.push(String(e)));
	await page.addInitScript(init);
	await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	const color = (id) => page.evaluate((i) => getComputedStyle(document.getElementById(i)).color, id);
	const before = await page.evaluate(() => window.V.length);

	// Styles added by scripts with the inline styles by hash: inserted empty, rules through CSSOM.
	await page.evaluate(() => {
		const s = document.createElement('style');
		s.id = 's1';
		s.textContent = '#c1 { color: rgb(0, 128, 0); }';
		document.head.appendChild(s);
	});
	check('hash mode: <style> added with appendChild() applied', 'rgb(0, 128, 0)' === await color('c1'), await color('c1'));
	check('hash mode: the element is empty, textContent gives the CSS', await page.evaluate(() => {
		const s = document.getElementById('s1');
		return 0 === s.childNodes.length && s.textContent.includes('#c1');
	}), await page.evaluate(() => document.getElementById('s1').childNodes.length + ' ' + document.getElementById('s1').textContent));
	await page.evaluate(() => {
		const s = document.createElement('style');
		document.head.appendChild(s);
		s.textContent = '#c2 { color: rgb(0, 0, 128); }';
	});
	check('hash mode: textContent set after the insertion applied', 'rgb(0, 0, 128)' === await color('c2'), await color('c2'));
	await page.evaluate(() => { document.getElementById('box').insertAdjacentHTML('beforeend', '<style>#c3 { color: rgb(128, 0, 0); }</style>'); });
	check('hash mode: <style> in insertAdjacentHTML() applied', 'rgb(128, 0, 0)' === await color('c3'), await color('c3'));
	await page.evaluate(() => {
		const d = document.createElement('div');
		d.innerHTML = '<style>#c4 { color: rgb(0, 128, 128); }</style>';
		document.body.appendChild(d);
	});
	check('hash mode: <style> in innerHTML of a detached element, then appended, applied (jQuery)', 'rgb(0, 128, 128)' === await color('c4'), await color('c4'));
	await page.evaluate(() => {
		const s = document.createElement('style');
		document.head.appendChild(s);
		s.appendChild(document.createTextNode('#c5 { color: rgb(128, 0, 128); }'));
	});
	check('hash mode: text node appended to a <style> applied', 'rgb(128, 0, 128)' === await color('c5'), await color('c5'));
	await page.evaluate(() => {
		const s = document.getElementById('s1');
		s.textContent += '#c6 { color: rgb(128, 128, 0); }';
		s.remove();
		document.head.appendChild(s);
	});
	check('hash mode: textContent += keeps the rules, also after moving the element', 'rgb(0, 128, 0)' === await color('c1') && 'rgb(128, 128, 0)' === await color('c6'), await color('c1') + ' ' + await color('c6'));
	await page.evaluate(() => {
		const s = document.createElement('style');
		document.head.appendChild(s);
		s.sheet.insertRule('#c7 { color: rgb(1, 2, 3); }');
	});
	check('hash mode: insertRule() on an empty <style> (CSS-in-JS) applied', 'rgb(1, 2, 3)' === await color('c7'), await color('c7'));
	await page.evaluate(() => {
		// jQuery (buildFragment): the nodes parsed with innerHTML are moved to a document fragment, then the fragment is appended.
		const tmp = document.createElement('div');
		tmp.innerHTML = '<span></span><style>#c8 { color: rgb(4, 5, 6); }</style>';
		const fragment = document.createDocumentFragment();
		while (tmp.firstChild) {
			fragment.appendChild(tmp.firstChild);
		}
		document.body.appendChild(fragment);
	});
	check('hash mode: <style> in a document fragment appended with appendChild() applied (jQuery append())', 'rgb(4, 5, 6)' === await color('c8'), await color('c8'));
	await page.evaluate(() => {
		const fragment = document.createDocumentFragment();
		const s = document.createElement('style');
		s.textContent = '#c9 { color: rgb(7, 8, 9); }';
		fragment.appendChild(s);
		document.body.insertBefore(fragment, document.body.firstChild);
	});
	check('hash mode: <style> in a document fragment inserted with insertBefore() applied', 'rgb(7, 8, 9)' === await color('c9'), await color('c9'));
	const V = await page.evaluate((n) => window.V.slice(n), before);
	check('hash mode: no violations from the converted styles', 0 === V.length, JSON.stringify(V));
	await page.evaluate(() => { document.body.appendChild(document.querySelector('style[data-not-whitelisted]')); });
	check('hash mode: a <style> of the page not whitelisted, moved by a script, stays blocked', 'rgb(255, 0, 0)' !== await color('unlisted'), await color('unlisted'));
	check('hash mode: no errors', 0 === errors.length, JSON.stringify(errors));
	await page.close();

	// Without the hash of the empty string in the policy (a page saved by a cache before 1.4.0)
	// the empty <style> has no sheet: the rules go in a constructed stylesheet.
	const old = await browser.newPage();
	await old.route('**/' + name + '.html', async (route) => {
		const response = await route.fetch();
		const headers = response.headers();
		headers['content-security-policy'] = headers['content-security-policy'].replace(/ 'sha256-47DEQ[^']*'/, '');
		await route.fulfill({ response, headers });
	});
	await old.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	await old.evaluate(() => {
		const s = document.createElement('style');
		s.textContent = '#c1 { color: rgb(0, 64, 0); }';
		document.head.appendChild(s);
	});
	const oldColor = await old.evaluate(() => getComputedStyle(document.getElementById('c1')).color);
	check('hash mode without the hash of the empty <style>: rules in a constructed stylesheet', 'rgb(0, 64, 0)' === oldColor && 1 === await old.evaluate(() => document.adoptedStyleSheets.length), oldColor);
	await old.close();

	// Scripts added by scripts: integrity from data-nunil-integrity, set before the insertion
	// (a wrong hash blocks the script, so the attribute is read when the request starts).
	const lib = fs.readFileSync(path.join(__dirname, 'static', 'lib.js'));
	const libIntegrity = 'sha256-' + crypto.createHash('sha256').update(lib).digest('base64');
	for (const [label, integrity, runs] of [['right hash', libIntegrity, true], ['wrong hash', 'sha256-AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', false]]) {
		const added = await browser.newPage();
		await added.route('**/' + name + '.html', async (route) => {
			const response = await route.fetch();
			const map = JSON.stringify({ [base + '/static/lib.js']: integrity }).replace(/"/g, '&quot;');
			const body = (await response.text()).replace(' src="/js/no-unsafe-inline-fix-style.js"', ' data-nunil-integrity="' + map + '" src="/js/no-unsafe-inline-fix-style.js"');
			await route.fulfill({ response, body });
		});
		await added.goto(base + '/' + name + '.html', { waitUntil: 'load' });
		await added.evaluate(() => {
			window.libRan = false;
			const s = document.createElement('script');
			s.id = 'added';
			s.src = '/static/lib.js?rand=7';
			s.onload = () => { window.libRan = true; };
			document.head.appendChild(s);
		});
		await added.waitForTimeout(300);
		const state = await added.evaluate(() => ({ ran: window.libRan, integrity: document.getElementById('added').getAttribute('integrity'), crossorigin: document.getElementById('added').getAttribute('crossorigin') }));
		check('hash mode: script added by a script, ' + label + ': integrity set before the insertion (rand removed for the lookup, no crossorigin for the same origin)', state.integrity === integrity && null === state.crossorigin && runs === state.ran, JSON.stringify(state));
		await added.close();
	}
}

/**
 * Inserts with each method a <style> (and an element with a style attribute) and returns the
 * colors: the methods other than appendChild() and insertBefore().
 */
async function insertionMethods(page) {
	return page.evaluate(() => {
		const methods = {
			append: (st, el) => { document.head.append(st); document.body.append(el); },
			prepend: (st, el) => { document.head.prepend(st); document.body.prepend(el); },
			before: (st, el) => { document.head.firstElementChild.before(st); document.body.firstElementChild.before(el); },
			after: (st, el) => { document.head.lastElementChild.after(st); document.body.lastElementChild.after(el); },
			replaceWith: (st, el) => {
				const a = document.createElement('i');
				document.head.appendChild(a);
				a.replaceWith(st);
				const b = document.createElement('i');
				document.body.appendChild(b);
				b.replaceWith(el);
			},
			replaceChildren: (st, el) => {
				const box = document.createElement('div');
				document.body.appendChild(box);
				box.replaceChildren(st, el);
			},
			replaceChild: (st, el) => {
				const a = document.createElement('i');
				document.head.appendChild(a);
				document.head.replaceChild(st, a);
				const b = document.createElement('i');
				document.body.appendChild(b);
				document.body.replaceChild(el, b);
			},
			insertAdjacentElement: (st, el) => { document.head.insertAdjacentElement('beforeend', st); document.body.insertAdjacentElement('beforeend', el); },
			textBefore: (st, el) => {
				const t = document.createTextNode('');
				document.body.appendChild(t);
				t.before(st, el);
			},
		};
		const result = {};
		let n = 0;
		for (const [name, insert] of Object.entries(methods)) {
			n++;
			const st = document.createElement('style');
			st.textContent = '#m' + n + ' { color: rgb(' + n + ', 50, 60); }';
			const el = document.createElement('p');
			el.id = 'm' + n;
			const at = document.createElement('p');
			at.id = 'a' + n;
			at.setAttribute('style', 'color: rgb(' + n + ', 70, 80)');
			const wrapper = document.createElement('div');
			wrapper.appendChild(el);
			wrapper.appendChild(at);
			insert(st, wrapper);
			result[name] = [getComputedStyle(el).color === 'rgb(' + n + ', 50, 60)', getComputedStyle(at).color === 'rgb(' + n + ', 70, 80)'];
		}
		const css = document.createElement('style');
		document.head.appendChild(css);
		css.append('#m1 { background-color: rgb(9, 9, 9); }');
		result['append() of text to a <style>'] = [getComputedStyle(document.getElementById('m1')).backgroundColor === 'rgb(9, 9, 9)', true];
		return result;
	});
}

async function otherInsertionMethods(browser, base, name) {
	console.log('\n' + name + ' (other insertion methods)');
	const page = await browser.newPage();
	const errors = [];
	page.on('pageerror', (e) => errors.push(String(e)));
	await page.addInitScript(init);
	await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	const before = await page.evaluate(() => window.V.length);
	const result = await insertionMethods(page);
	for (const [method, ok] of Object.entries(result)) {
		check(name + ': ' + method + '(): <style> applied, style attribute applied', ok[0] && ok[1], JSON.stringify(ok));
	}
	const V = await page.evaluate((n) => window.V.slice(n), before);
	check(name + ': no violations from the other insertion methods', 0 === V.length, JSON.stringify(V));
	check(name + ': no errors', 0 === errors.length, JSON.stringify(errors));
	await page.close();
}

async function scriptsAddedByScripts(browser, base, name) {
	console.log('\n' + name + ' (scripts added by scripts)');
	for (const emulation of [false, true]) {
		const page = await browser.newPage();
		const errors = [];
		page.on('pageerror', (e) => errors.push(String(e)));
		await page.route('**/' + name + '.html', async (route) => {
			const response = await route.fetch();
			let body = await response.text();
			if (emulation) {
				// As WordPress prints it with emulate_strict-dynamic and nonce_document_write: just after fix-style.js.
				body = body.replace(/<script ([^>]*)data-nunil-write-nonce="0"([^>]*)src="\/js\/no-unsafe-inline-fix-style\.js"([^>]*)><\/script>/, (m, a, b, c) => '<script ' + a + 'data-nunil-write-nonce="1"' + b + 'src="/js/no-unsafe-inline-fix-style.js"' + c + '></script><script ' + a + 'data-nunil-write-nonce="1"' + b + 'src="/js/no-unsafe-inline-strict-dynamic.js"' + c + '></script>');
			}
			await route.fulfill({ response, body });
		});
		await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
		const label = emulation ? 'with the emulation of strict-dynamic: ' : 'without the emulation of strict-dynamic: ';
		const loaded = await page.evaluate(() => null !== document.querySelector('script[src*="strict-dynamic"]'));
		check(label + 'emulation script loaded as expected', loaded === emulation && 0 === errors.length, loaded + ' ' + JSON.stringify(errors));
		await page.evaluate(() => {
			window.inlineRan = false;
			window.fragmentRan = false;
			const s = document.createElement('script');
			s.textContent = 'window.inlineRan = true;';
			document.head.appendChild(s);
			const f = document.createDocumentFragment();
			const t = document.createElement('script');
			t.textContent = 'window.fragmentRan = true;';
			f.appendChild(t);
			document.body.insertBefore(f, document.body.firstChild);
			window.appendRan = false;
			const a = document.createElement('script');
			a.textContent = 'window.appendRan = true;';
			document.head.append(a);
		});
		const ran = await page.evaluate(() => [window.inlineRan, window.fragmentRan, window.appendRan]);
		check(label + 'inline <script> added with appendChild(), in a fragment and with append() ' + (emulation ? 'run (nonce)' : 'blocked (no nonce, no strict-dynamic in the policy)'), ran.every((r) => r === emulation), JSON.stringify(ran));
		const written = await page.evaluate(() => window.nunilWriteScriptNonce('<script>var x = 1;</script>'));
		check(label + '<script> written with document.write() ' + (emulation ? 'with' : 'without') + ' the nonce (nonce_document_write ' + (emulation ? '1' : '0') + ')', emulation === / nonce="/.test(written), written);
		await page.close();
	}
}

/**
 * HTML documents created as blob: by the scripts of the page, as the canvas of the block editor
 * (@wordpress/block-editor builds its HTML and loads it with URL.createObjectURL()).
 */
async function blobDocuments(browser, base, name) {
	console.log('\n' + name + ' (documents created as blob:)');
	// With the inline styles by hash the <style> of the HTML is converted (CSSOM) instead of
	// receiving the nonce.
	const hash = name.includes('sha256');
	for (const writeNonce of (hash ? [false] : [false, true])) {
		const page = await browser.newPage();
		const errors = [];
		page.on('pageerror', (e) => errors.push(String(e)));
		await page.route('**/' + name + '.html', async (route) => {
			const response = await route.fetch();
			let body = await response.text();
			if (writeNonce) {
				body = body.replace('data-nunil-write-nonce="0"', 'data-nunil-write-nonce="1"');
			}
			// As on a site with 'strict-dynamic' and blob: frames (the policy of the editor of the user).
			const headers = response.headers();
			headers['content-security-policy'] = headers['content-security-policy'].replace("script-src 'self'", "script-src 'self' 'strict-dynamic'").replace("frame-src 'self'", "frame-src 'self' blob:");
			await route.fulfill({ response, body, headers });
		});
		await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
		const label = name + ': blob: document, nonce_document_write ' + (writeNonce ? '1' : '0') + ': ';
		const state = await page.evaluate(async () => {
			const html = '<!doctype html>\n<html>\n\t<head>\n\t\t<meta charset="utf-8">\n\t\t<base href="' + location.href + '">\n'
				+ '\t\t<style>body { background-color: rgb(1, 2, 3); }</style>\n'
				+ '\t\t<link rel="stylesheet" href="/static/style.css">\n'
				+ '\t\t<script src="/static/lib.js"></script>\n'
				+ '\t</head>\n\t<body style="margin: 3px"><script>window.inlineRan = true; window.text = \'<b style="x"></b><style>a{}</style>\';</script>'
				+ '<p id="p">àè</p><p id="q" title="a style=b >" style="color: rgb(7, 8, 9)">q</p><!-- <i style="x"> --></body>\n</html>';
			const iframe = document.createElement('iframe');
			const loaded = new Promise((resolve) => { iframe.onload = resolve; });
			iframe.src = URL.createObjectURL(new Blob([html], { type: 'text/html' }));
			document.body.appendChild(iframe);
			await loaded;
			const w = iframe.contentWindow;
			const d = iframe.contentDocument;
			// As the components of WordPress (registerDocument/injectStyle) and React do from the page.
			const style = d.createElement('style');
			style.appendChild(d.createTextNode('#p { color: rgb(4, 5, 6); }'));
			d.head.appendChild(style);
			return {
				copy: typeof w.nativeAppendChild === 'function' && w.Element.prototype.appendChild !== w.nativeAppendChild,
				background: w.getComputedStyle(d.body).backgroundColor,
				color: w.getComputedStyle(d.getElementById('p')).color,
				text: d.getElementById('p').textContent,
				attribute: w.getComputedStyle(d.getElementById('q')).color,
				title: d.getElementById('q').title,
				margin: w.getComputedStyle(d.body).marginTop,
				script: d.querySelector('body script').textContent,
				comment: (Array.from(d.body.childNodes).find((node) => 8 === node.nodeType) || { data: '' }).data,
				left: d.querySelectorAll('[data-nunil-blob-css], [data-nunil-style]').length,
				lib: true === w.libLoaded,
				inline: true === w.inlineRan,
			};
		});
		check(label + 'a copy of fix-style.js runs in the new document', state.copy, JSON.stringify(state));
		check(label + '<style> of the HTML applied' + (hash ? ' (CSSOM)' : ' (nonce)'), 'rgb(1, 2, 3)' === state.background, state.background);
		check(label + 'style attributes of the HTML applied (CSSOM)', 'rgb(7, 8, 9)' === state.attribute && '3px' === state.margin && 0 === state.left, JSON.stringify(state));
		check(label + 'content of <script>, comments and attribute values unchanged', 'window.inlineRan = true; window.text = \'<b style="x"></b><style>a{}</style>\';' === state.script && ' <i style="x"> ' === state.comment && 'a style=b >' === state.title, JSON.stringify(state));
		check(label + '<style> added to the new document by a script of the page applied' + (hash ? ' (CSSOM)' : ''), 'rgb(4, 5, 6)' === state.color, state.color);
		check(label + 'charset kept', 'àè' === state.text, state.text);
		check(label + '<script> of the HTML ' + (writeNonce ? 'run (nonce)' : 'blocked (strict-dynamic, no nonce)'), state.lib === writeNonce && state.inline === writeNonce, JSON.stringify(state));
		const blobs = await page.evaluate(async () => {
			const plain = await new Blob(['<script>x</script>'], { type: 'text/plain' }).text();
			const bytes = await new Blob([new TextEncoder().encode('<style>a{}</style>')], { type: 'text/html' }).text();
			class Sub extends Blob {}
			const sub = new Sub(['a'], { type: 'text/html' });
			let call = false;
			try {
				Blob(['a']);
			} catch (e) {
				call = e instanceof TypeError;
			}
			return { plain, bytes, sub: sub instanceof Sub && sub instanceof Blob && 'function' === typeof sub.text, blob: new Blob(['a']) instanceof Blob, call };
		});
		check(label + 'other Blobs unchanged, Blob still a constructor', '<script>x</script>' === blobs.plain && '<style>a{}</style>' === blobs.bytes && blobs.sub && blobs.blob && blobs.call, JSON.stringify(blobs));
		check(label + 'no errors', 0 === errors.length, JSON.stringify(errors));
		await page.close();
	}
}

/**
 * Same-origin iframes written with document.write(), as the iframe of TinyMCE (the classic
 * editor): doc.open(); doc.write(iframeHTML); doc.close(), then addStyle() from the page.
 */
async function frameDocuments(browser, base, name) {
	console.log('\n' + name + ' (iframes written with document.write())');
	const hash = name.includes('sha256');
	for (const writeNonce of (hash ? [false] : [false, true])) {
		const page = await browser.newPage();
		const errors = [];
		page.on('pageerror', (e) => errors.push(String(e)));
		await page.route('**/' + name + '.html', async (route) => {
			const response = await route.fetch();
			let body = await response.text();
			if (writeNonce) {
				body = body.replace('data-nunil-write-nonce="0"', 'data-nunil-write-nonce="1"');
			}
			const headers = response.headers();
			headers['content-security-policy'] = headers['content-security-policy'].replace("script-src 'self'", "script-src 'self' 'strict-dynamic'");
			await route.fulfill({ response, body, headers });
		});
		await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
		const label = name + ': iframe written with document.write(), nonce_document_write ' + (writeNonce ? '1' : '0') + ': ';
		const state = await page.evaluate(() => {
			const iframe = document.createElement('iframe');
			document.body.appendChild(iframe);
			const doc = iframe.contentWindow.document;
			doc.open();
			doc.write('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />'
				+ '<style>body { background-color: rgb(1, 2, 3); }</style></head>'
				+ '<body id="tinymce" style="margin: 3px"><p id="p">àè</p><script>window.inlineRan = true;</script></body></html>');
			doc.close();
			// TinyMCE addStyle(): empty <style> first in <head>, then a text node.
			const style = doc.createElement('style');
			style.id = 'mceDefaultStyles';
			const head = doc.getElementsByTagName('head')[0];
			head.insertBefore(style, head.firstChild);
			style.appendChild(doc.createTextNode('#p { color: rgb(4, 5, 6); }'));
			const w = iframe.contentWindow;
			return {
				installed: true === w.nunilFixStyleInstalled && typeof w.nativeAppendChild === 'function' && w.Element.prototype.appendChild !== w.nativeAppendChild,
				background: w.getComputedStyle(doc.body).backgroundColor,
				margin: w.getComputedStyle(doc.body).marginTop,
				color: w.getComputedStyle(doc.getElementById('p')).color,
				text: doc.getElementById('p').textContent,
				inline: true === w.inlineRan,
				left: doc.querySelectorAll('[data-nunil-blob-css], [data-nunil-style]').length,
			};
		});
		check(label + 'fix-style.js installed in the iframe', state.installed, JSON.stringify(state));
		check(label + '<style> of the HTML applied' + (hash ? ' (CSSOM)' : ' (nonce)'), 'rgb(1, 2, 3)' === state.background, state.background);
		check(label + 'style attribute of the HTML applied (CSSOM)', '3px' === state.margin && 0 === state.left, JSON.stringify(state));
		check(label + '<style> added by addStyle() applied' + (hash ? ' (CSSOM)' : ''), 'rgb(4, 5, 6)' === state.color, state.color);
		check(label + 'charset kept', 'àè' === state.text, state.text);
		if (!hash) {
			check(label + '<script> of the HTML ' + (writeNonce ? 'run (nonce)' : 'blocked (no nonce)'), state.inline === writeNonce, JSON.stringify(state));
		}
		const dom = await page.evaluate(() => {
			// An empty iframe filled only with the methods of the DOM (no open() or write()).
			const iframe = document.createElement('iframe');
			document.body.appendChild(iframe);
			const doc = iframe.contentDocument;
			const p = doc.createElement('p');
			p.id = 'p';
			doc.body.appendChild(p);
			const style = doc.createElement('style');
			style.textContent = '#p { color: rgb(4, 5, 6); }';
			doc.head.appendChild(style);
			const w = iframe.contentWindow;
			return { installed: true === w.nunilFixStyleInstalled, color: w.getComputedStyle(p).color };
		});
		check(label.replace('written with document.write()', 'filled with the DOM') + '<style> added with appendChild() applied' + (hash ? ' (CSSOM)' : ' (nonce)'), dom.installed && 'rgb(4, 5, 6)' === dom.color, JSON.stringify(dom));
		// Empty iframes reached only through window.frames or by name (since 1.4.0): inserted with
		// appendChild() and with innerHTML, never read through contentWindow or contentDocument.
		const named = await page.evaluate(() => {
			const results = {};
			const fill = (w, key) => {
				const doc = w.document;
				const p = doc.createElement('p');
				p.id = 'p';
				doc.body.appendChild(p);
				const style = doc.createElement('style');
				style.textContent = '#p { color: rgb(7, 8, 9); }';
				doc.head.appendChild(style);
				results[key] = { installed: true === w.nunilFixStyleInstalled, color: w.getComputedStyle(p).color };
			};
			const iframe = document.createElement('iframe');
			iframe.name = 'nunilNamedFrame';
			document.body.appendChild(iframe);
			fill(window.nunilNamedFrame, 'appendChild');
			const box = document.createElement('div');
			document.body.appendChild(box);
			box.innerHTML = '<iframe name="nunilHtmlFrame"></iframe>';
			fill(window.frames[window.frames.length - 1], 'innerHTML');
			return results;
		});
		['appendChild', 'innerHTML'].forEach((key) => {
			const r = named[key] || {};
			check(label.replace('written with document.write()', 'inserted with ' + key + '() and reached through window.frames') + '<style> applied', true === r.installed && 'rgb(7, 8, 9)' === r.color, JSON.stringify(r));
		});
		if (!hash && !writeNonce) {
			// An iframe that loads a page is left alone, even if read before the page is loaded.
			const plain = await page.evaluate(async () => {
				const iframe = document.createElement('iframe');
				const loaded = new Promise((resolve) => { iframe.onload = resolve; });
				iframe.src = '/static/plain.html';
				document.body.appendChild(iframe);
				const early = iframe.contentWindow;
				await loaded;
				return { early: early === iframe.contentWindow, installed: undefined !== iframe.contentWindow.nunilFixStyleInstalled };
			});
			check(label + 'an iframe that loads a page is not touched', !plain.installed, JSON.stringify(plain));
			// An empty iframe inserted first and then given the src of a page of the site: the
			// window of the initial about:blank document is reused by the page (since 1.4.0).
			const later = await page.evaluate(async () => {
				const iframe = document.createElement('iframe');
				document.body.appendChild(iframe);
				const loaded = new Promise((resolve) => { iframe.onload = resolve; });
				iframe.src = '/static/plain.html';
				await loaded;
				const w = iframe.contentWindow;
				return { installed: undefined !== w.nunilFixStyleInstalled, appendChild: w.Element.prototype.appendChild === w.Node.prototype.appendChild };
			});
			check(label + 'an empty iframe inserted and then given the src of a page is not touched', !later.installed, JSON.stringify(later));
		}
		check(label + 'no errors', 0 === errors.length, JSON.stringify(errors));
		await page.close();
	}
}

/**
 * Styles inserted at the top of a shadow root and inside its elements (since 1.4.0).
 */
async function shadowRoots(browser, base, name) {
	console.log('\n' + name + ' (shadow roots)');
	const page = await browser.newPage();
	const errors = [];
	page.on('pageerror', (e) => errors.push(String(e)));
	await page.addInitScript(init);
	await page.goto(base + '/' + name + '.html', { waitUntil: 'load' });
	const before = await page.evaluate(() => window.V.length);
	await page.evaluate(() => {
		window.SR = {};
		let n = 0;
		const host = (mode) => {
			const h = document.createElement('div');
			document.body.appendChild(h);
			const root = h.attachShadow({ mode: mode || 'open' });
			window.SR[++n] = root;
			return root;
		};
		const css = (k) => 'p { color: rgb(' + k + ', 10, 20); }';
		host().innerHTML = '<style>' + css(1) + '</style><p>x</p>';
		let r = host();
		let st = document.createElement('style');
		st.textContent = css(2);
		r.appendChild(st);
		r.appendChild(document.createElement('p'));
		r = host();
		r.appendChild(document.createElement('p'));
		st = document.createElement('style');
		st.textContent = css(3);
		r.insertBefore(st, r.firstChild);
		r = host();
		st = document.createElement('style');
		st.textContent = css(4);
		r.append(st, document.createElement('p'));
		r = host();
		st = document.createElement('style');
		st.textContent = css(5);
		r.replaceChildren(st, document.createElement('p'));
		host().innerHTML = '<p style="color: rgb(6, 10, 20)">x</p>';
		r = host();
		const p7 = document.createElement('p');
		p7.setAttribute('style', 'color: rgb(7, 10, 20)');
		r.appendChild(p7);
		r = host();
		const div = document.createElement('div');
		r.appendChild(div);
		div.innerHTML = '<p style="color: rgb(8, 10, 20)">x</p>';
		r = host('closed');
		r.innerHTML = '<style>' + css(9) + '</style><p>x</p>';
		r = host();
		if (typeof r.setHTMLUnsafe === 'function') {
			r.setHTMLUnsafe('<style>' + css(10) + '</style><p style="background-color: rgb(10, 10, 20)">x</p>');
		} else {
			r.innerHTML = '<style>' + css(10) + '</style><p style="background-color: rgb(10, 10, 20)">x</p>';
		}
	});
	// setHTMLUnsafe() of an element, with declarative shadow roots nested on two levels.
	const declarative = await page.evaluate(async () => {
		if (typeof Element.prototype.setHTMLUnsafe !== 'function') {
			return null;
		}
		const h = document.createElement('div');
		document.body.appendChild(h);
		h.setHTMLUnsafe(
			'<div id="d1"><template shadowrootmode="open">' +
				'<style>p { color: rgb(11, 10, 20); }</style><p id="p1">1</p><p id="p2" style="color: rgb(12, 10, 20)">2</p>' +
				'<div id="d2"><template shadowrootmode="open">' +
					'<style>p { color: rgb(13, 10, 20); }</style><p id="p3">3</p><p id="p4" style="color: rgb(14, 10, 20)">4</p>' +
				'</template></div>' +
			'</template></div>'
		);
		await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 50)));
		const r1 = h.querySelector('#d1').shadowRoot;
		const r2 = r1.querySelector('#d2').shadowRoot;
		const color = (root, id) => getComputedStyle(root.querySelector('#' + id)).color;
		return [color(r1, 'p1'), color(r1, 'p2'), color(r2, 'p3'), color(r2, 'p4')];
	});
	if (null !== declarative) {
		const expected = ['rgb(11, 10, 20)', 'rgb(12, 10, 20)', 'rgb(13, 10, 20)', 'rgb(14, 10, 20)'];
		const what = ['<style>', 'style attribute', 'nested <style>', 'nested style attribute'];
		expected.forEach((value, i) => {
			check(name + ': setHTMLUnsafe() with declarative shadow roots: ' + what[i] + ' applied', value === declarative[i], declarative[i]);
		});
	}
	await page.waitForTimeout(100);
	const colors = await page.evaluate(() => {
		const out = {};
		for (const k of Object.keys(window.SR)) {
			const p = window.SR[k].querySelector('p');
			out[k] = getComputedStyle(p).color + '|' + getComputedStyle(p).backgroundColor;
		}
		return out;
	});
	const labels = {
		1: 'innerHTML of the shadow root: <style>',
		2: 'appendChild() to the shadow root: <style>',
		3: 'insertBefore() in the shadow root: <style>',
		4: 'append() to the shadow root: <style>',
		5: 'replaceChildren() of the shadow root: <style>',
		6: 'innerHTML of the shadow root: style attribute',
		7: 'appendChild() to the shadow root: element with style attribute',
		8: 'innerHTML of an element in a shadow root: style attribute',
		9: 'closed shadow root: <style> in innerHTML',
		10: 'setHTMLUnsafe() of the shadow root: <style> and style attribute',
	};
	for (const [k, label] of Object.entries(labels)) {
		const [color, background] = (colors[k] || '').split('|');
		const ok = '10' === k ? 'rgb(10, 10, 20)' === color && 'rgb(10, 10, 20)' === background : 'rgb(' + k + ', 10, 20)' === color;
		check(name + ': ' + label + ' applied', ok, colors[k]);
	}
	const V = await page.evaluate((n) => window.V.slice(n), before);
	check(name + ': no violations from the shadow roots', 0 === V.length, JSON.stringify(V));
	check(name + ': no errors', 0 === errors.length, JSON.stringify(errors));
	await page.close();
}

(async () => {
	const server = await serve();
	const base = 'http://127.0.0.1:' + server.address().port;
	const engine = process.env.NUNIL_BROWSER || 'chromium';
	if (!['chromium', 'firefox', 'webkit'].includes(engine)) {
		console.error('NUNIL_BROWSER must be chromium, firefox or webkit, not "' + engine + '"');
		process.exit(2);
	}
	const executablePath = process.env.NUNIL_BROWSER_PATH || ('chromium' === engine ? process.env.NUNIL_CHROME : undefined);
	let browser;
	try {
		browser = await playwright[engine].launch(executablePath ? { executablePath } : {});
	} catch (e) {
		console.error('Cannot start ' + engine + ' (npx playwright install ' + engine + '?): ' + e.message);
		server.close();
		process.exit(2);
	}
	console.log(engine + ' ' + browser.version());
	try {
		await eventHandlers(browser, base, 'event-handlers');
		await eventHandlers(browser, base, 'event-handlers-sha256');
		await inlineStyles(browser, base, 'inline-styles');
		await inlineStyles(browser, base, 'inline-styles-sha256');
		await mutationXss(browser, base, 'mutation-xss');
		await mutationXss(browser, base, 'mutation-xss-sha256');
		await fixStyle(browser, base, 'fix-style');
		await fixStyleHash(browser, base, 'fix-style-sha256');
		await scriptsAddedByScripts(browser, base, 'fix-style');
		await otherInsertionMethods(browser, base, 'fix-style');
		await otherInsertionMethods(browser, base, 'fix-style-sha256');
		await blobDocuments(browser, base, 'fix-style');
		await blobDocuments(browser, base, 'fix-style-sha256');
		await frameDocuments(browser, base, 'fix-style');
		await frameDocuments(browser, base, 'fix-style-sha256');
		await shadowRoots(browser, base, 'fix-style');
		await shadowRoots(browser, base, 'fix-style-sha256');
	} finally {
		await browser.close();
		server.close();
	}
	const failed = results.filter((r) => !r.ok).length;
	console.log(`\n${results.length - failed}/${results.length} checks passed`);
	process.exit(failed ? 1 : 0);
})();
