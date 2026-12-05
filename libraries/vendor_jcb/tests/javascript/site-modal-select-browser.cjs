const assert = require('node:assert/strict');
const {existsSync, readFileSync} = require('node:fs');
const {createRequire} = require('node:module');
const {resolve} = require('node:path');
const {after, before, test} = require('node:test');

const {chromium} = createRequire(resolve(__dirname, '../gui/package.json'))('playwright');
const source = (path) => readFileSync(resolve(__dirname, path), 'utf8');
const core = '../.runtime/joomla-cms/build/media_source/system/js/';
const assets = {
	'/field.js': source(core + 'fields/modal-content-select-field.es6.js'),
	'/dialog.js': source(core + 'joomla-dialog.w-c.es6.js'),
	'/content.js': source(core + 'modal-content-select.es6.js'),
};

let browser;
before(async () => {
	browser = await chromium.launch({headless: true, executablePath: process.env.CHROMIUM_EXECUTABLE_PATH || undefined});
});
after(async () => browser?.close());

function field(id, selectUrl = '/picker') {
	const button = (action) => `<button type="button" data-button-action="${action}"
		${action === 'edit' ? 'data-checkin-url="/dismiss"' : ''} data-modal-config='{"popupType":"iframe","src":"${action === 'select' ? selectUrl : '/picker'}"}'>${action}</button>`;
	return `<div class="jcb-site-modal-select" id="${id}" data-jcb-edit-value="">
		<div class="js-modal-content-select-field" data-jcb-picker="shipment.lines.country" data-key-name="guid">
			<div class="input-group"><input class="js-input-title" readonly>${button('select')}${button('clear')}</div>
			<input class="js-input-value" type="hidden">
		</div>
		<template class="jcb-modal-edit-button">${button('edit')}</template>
	</div>`;
}

for (const folder of [4, 6]) {
	test(`template ${folder}: real Joomla iframe messages update only the matching field and row`, async () => {
		const script = source(`../../../../admin/compiler/joomla_${folder}/site-modal-select.js`);
		const page = await browser.newPage();
		const errors = [];
		const dismissed = [];
		page.on('pageerror', error => errors.push(error.message));
		const options = `<script>window.Joomla = { Text: { _: (key, def) => def }, getOptions: (key, def) => def, request: ({url, method, data}) => fetch(url, {method, body: data}) };</script>`;
		await page.route('https://site.example/**', async (route) => {
			const path = new URL(route.request().url()).pathname;
			if (path === '/') {
				await route.fulfill({contentType: 'text/html', body: `<!doctype html>${options}
					<script type="importmap">{"imports":{"joomla.dialog":"/dialog.js"}}</script>
					<script type="module" src="/field.js"></script><script defer src="/local.js"></script>
					<section>${field('first')}</section><section id="new-rows"></section><template id="row-template">${field('clone')}</template>`});
			} else if (path === '/picker') {
				await route.fulfill({contentType: 'text/html', body: `<!doctype html>${options}<script defer src="/content.js"></script>
					<button data-content-select data-id="a-guid" data-title="My country" data-picker="shipment.lines.country" data-can-edit="1">Owned</button>
					<button data-content-select data-id="b-guid" data-title="Other country" data-picker="shipment.lines.country" data-can-edit="0">Other</button>`});
			} else if (path === '/dismiss') {
				dismissed.push({url: new URL(route.request().url()), method: route.request().method()});
				await route.fulfill({status: 204});
			} else if (path === '/local.js' || assets[path]) {
				await route.fulfill({contentType: 'text/javascript', body: path === '/local.js' ? script : assets[path]});
			} else {
				await route.abort();
			}
		});
		try {
			await page.goto('https://site.example/');
			assert.equal(await page.locator('#first [data-button-action="edit"]').count(), 0);
			await page.locator('#first button', {hasText: 'select'}).click();
			await page.frameLocator('iframe').getByRole('button', {name: 'Owned'}).click();
			const edit = page.locator('#first [data-button-action="edit"]');
			await edit.waitFor();
			assert.equal(await page.locator('#first .js-input-value').inputValue(), 'a-guid');

			await page.evaluate(() => {
				const row = document.querySelector('#new-rows');
				row.append(document.querySelector('#row-template').content.cloneNode(true));
				row.dispatchEvent(new CustomEvent('joomla:updated', {bubbles: true}));
				row.dispatchEvent(new CustomEvent('subform-row-add', {bubbles: true, detail: {row}}));
			});
			await page.locator('#clone [data-button-action="select"]').click();
			await page.frameLocator('iframe').getByRole('button', {name: 'Other'}).click();
			await page.locator('iframe').waitFor({state: 'detached'});
			assert.equal(await page.locator('#clone .js-input-value').inputValue(), 'b-guid');
			assert.equal(await page.locator('#clone [data-button-action="edit"]').count(), 0);
			assert.equal(await edit.count(), 1, 'selecting in the clone must not change the original row');

			await edit.click();
			const initialUrl = new URL(await page.locator('iframe').getAttribute('src'));
			const firstTicket = initialUrl.searchParams.get('pickerDialog');
			assert.match(firstTicket, /^[a-f0-9]{32}$/);
			assert.equal(initialUrl.searchParams.get('guid'), 'a-guid', 'edit opens the actual relationship key');
			const closed = page.waitForResponse((response) => new URL(response.url()).pathname === '/dismiss');
			await page.keyboard.press('Escape');
			await closed;
			assert.equal(dismissed[0].method, 'POST');
			assert.equal(dismissed[0].url.searchParams.get('pickerDialog'), firstTicket);
			assert.equal(dismissed[0].url.searchParams.get('guid'), 'a-guid');

			await edit.click();
			const nextUrl = new URL(await page.locator('iframe').getAttribute('src'));
			assert.notEqual(nextUrl.searchParams.get('pickerDialog'), firstTicket);
			await page.frameLocator('iframe').getByRole('button', {name: 'Other'}).click();
			await edit.waitFor({state: 'detached'});
			assert.equal(await page.locator('#first .js-input-value').inputValue(), 'b-guid');
			assert.deepEqual(errors, []);
		} finally {
			await page.close();
		}
	});
}

// The subform filtering feature can be developed on its own branch. When both are installed,
// run the actual sibling runtime regardless of script order and exercise its two transports.
const contextScript = process.env.JCB_MODAL_CONTEXT_JS || resolve(__dirname,
	'../../VDM.Joomla/src/Componentbuilder/Compiler/Architecture/Field/ModalSelect/modal-select.js');
if (existsSync(contextScript)) {
	for (const folder of [4, 6]) {
		for (const large of [false, true]) {
			test(`template ${folder}: native site picker with ${large ? 'stored' : 'inline'} subform filters and unique keys`, async () => {
				const origin = 'https://site.example';
				const route = '/subdir/index.php?option=com_demo&task=display.jcbModalSelect&view=countries&titleKey=guid'
					+ '&picker=shipment.lines.country&pickerParent=11&filter%5Bpublished%5D=1';
				const total = large ? 72 : 2;
				const rows = Array.from({length: total}, (_, i) => {
					const prefix = `jform[lines][lines${i}]`;
					const markup = field('row' + i, route)
						.replace('data-key-name="guid"', 'data-key-name="guid" data-jcb-key="guid" data-jcb-unique-in-subform="true"'
							+ ' data-jcb-cascade-filters="region_id=form.region" data-jcb-modal-filters="type=form.kind"'
							+ ' data-jcb-modal-filter-visibility="hide_preset"')
						.replace('class="js-input-value" type="hidden"', `class="js-input-value" name="${prefix}[country]" type="hidden" value="${i ? 'existing-country-' + i : ''}"`);
					return `<div class="group" data-base-name="lines" data-group="lines${i}">${markup}</div>`;
				}).join('');
				const page = await browser.newPage();
				const errors = [];
				const stores = [];
				const openings = new Map();
				const requests = [];
				page.on('pageerror', error => errors.push(error.message));
				await page.route(origin + '/**', async (intercept) => {
					const req = intercept.request();
					const url = new URL(req.url());
					const options = '<script>window.Joomla={Text:{_:(key,fallback)=>fallback},getOptions:(key)=>key==="csrf.token"?"test_token":null}</script>';
					if (url.pathname === '/subdir/public-countries') {
						const scripts = folder === 4 ? ['/features.js', '/site.js'] : ['/site.js', '/features.js'];
						return intercept.fulfill({contentType: 'text/html', body: `<!doctype html>${options}
							<script type="importmap">{"imports":{"joomla.dialog":"/dialog.js"}}</script>
							<script type="module" src="/field.js"></script><script type="module" src="/subform.js"></script>
							${scripts.map(src => '<script defer src="' + src + '"></script>').join('')}
							<form><input name="jform[region]" value="South"><input name="jform[kind]" value="province">
							<joomla-field-subform name="jform[lines]" repeatable-element=".group" minimum="0" maximum="150">${rows}<template class="subform-repeatable-template-section"><div class="group" data-base-name="lines" data-group="linesX"></div></template></joomla-field-subform>
							</form>`});
					}
					if (url.pathname === '/subdir/index.php') {
						// The sibling's endpoint stores and retrieves the handle by list name, independent of the public site view.
						if (url.searchParams.get('view') !== 'countries') return intercept.fulfill({status: 400});
						if (url.searchParams.get('task') === 'modalcontext.store') {
							const body = new URLSearchParams(req.postData());
							const data = JSON.parse(body.get('jcb_modal'));
							stores.push({data, token: body.get('test_token'), method: req.method()});
							openings.set(data.opening, data);
							return intercept.fulfill({json: {success: true, data: {opening: data.opening}}});
						}
						const context = url.searchParams.has('jcb_modal') ? JSON.parse(url.searchParams.get('jcb_modal'))
							: openings.get(url.searchParams.get('jcb_modal_opening'));
						if (!context) return intercept.fulfill({status: 410});
						requests.push({url, context});
						return intercept.fulfill({contentType: 'text/html', body: `${options}<script defer src="/content.js"></script>
							<button data-content-select data-id="my-country" data-title="My country"
								data-picker="shipment.lines.country" data-can-edit="1">Owned</button>`});
					}
					const scripts = {
						...assets, '/subform.js': source(core + 'fields/joomla-field-subform.w-c.es6.js'),
						'/features.js': readFileSync(contextScript, 'utf8'),
						'/site.js': source(`../../../../admin/compiler/joomla_${folder}/site-modal-select.js`),
					};
					if (scripts[url.pathname]) return intercept.fulfill({contentType: 'text/javascript', body: scripts[url.pathname]});
					return intercept.abort();
				});
				try {
					await page.goto(origin + '/subdir/public-countries');
					await page.locator('#row0 [data-button-action="select"]').click();
					await page.frameLocator('iframe').getByRole('button', {name: 'Owned'}).click();
					await page.locator('#row0 [data-button-action="edit"]').waitFor();
					assert.equal(requests.length, 1);
					const {url, context} = requests[0];
					assert.equal(url.searchParams.get('task'), 'display.jcbModalSelect');
					assert.equal(url.searchParams.get('pickerParent'), '11');
					assert.equal(url.searchParams.get('picker'), 'shipment.lines.country');
					assert.equal(url.searchParams.get('test_token'), '1');
					assert.equal(url.searchParams.has('jcb_modal_opening'), large);
					assert.deepEqual(context.cascade, {region_id: 'South'});
					assert.deepEqual(context.presets, {published: '1', type: 'province'});
					assert.equal(context.visibility, 'hide_preset');
					assert.equal(context.key, 'guid');
					assert.deepEqual(context.exclude, Array.from({length: total - 1}, (_, i) => 'existing-country-' + (i + 1)));
					assert.equal(stores.length, large ? 1 : 0);
					if (large) {
						assert.equal(stores[0].method, 'POST');
						assert.equal(stores[0].token, '1');
					}
					assert.equal(await page.locator('#row0 .js-input-value').inputValue(), 'my-country');
					await page.locator('input[name="jform[region]"]').fill('');
					assert.equal(await page.locator('#row0 .js-input-value').inputValue(), '');
					assert.equal(await page.locator('#row0 [data-button-action="edit"]').count(), 0);
					assert.equal(await page.locator('#row0 [data-button-action="select"]').isDisabled(), true);
					assert.deepEqual(errors, []);
				} finally {
					await page.close();
				}
			});
		}
	}
}
