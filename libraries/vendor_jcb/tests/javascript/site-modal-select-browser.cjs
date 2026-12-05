const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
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

function field(id) {
	const button = (action) => `<button type="button" data-button-action="${action}"
		${action === 'edit' ? 'data-checkin-url="/dismiss"' : ''} data-modal-config='{"popupType":"iframe","src":"/picker"}'>${action}</button>`;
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
