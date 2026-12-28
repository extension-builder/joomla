const assert = require('node:assert/strict');
const { readFileSync, existsSync } = require('node:fs');
const { createRequire } = require('node:module');
const { resolve, join } = require('node:path');
const { test, before, after } = require('node:test');

const { chromium } = createRequire(resolve(__dirname, '../gui/package.json'))('playwright');
const root = process.env.JCB_JOOMLA_ROOT || resolve(__dirname, '../.runtime/joomla-cms');
const system = [join(root, 'media_source/system/js'), join(root, 'build/media_source/system/js')]
	.find(path => existsSync(join(path, 'fields/modal-content-select-field.es6.js')));
if (!system) throw new Error('Set JCB_JOOMLA_ROOT to a Joomla source checkout containing ModalSelect.');
const scripts = new Map([
	['/dialog.js', join(system, 'joomla-dialog.w-c.es6.js')],
	['/subform.js', join(system, 'fields/joomla-field-subform.w-c.es6.js')],
	['/field.js', join(system, 'fields/modal-content-select-field.es6.js')],
	['/features.js', resolve(__dirname, '../../VDM.Joomla/src/Componentbuilder/Compiler/Architecture/Field/ModalSelect/modal-select.js')],
]);
let browser;
before(async () => {
	browser = await chromium.launch({ executablePath: process.env.CHROMIUM_EXECUTABLE_PATH || undefined });
});
after(async () => browser?.close());

function field(prefix, slot, value, title, attributes) {
	const src = '/administrator/index.php?option=com_school&view=' + slot + '&layout=modal&titleKey=title'
		+ '&filter_published=1&filter%5Bprogramme%5D=old';
	const config = JSON.stringify({ popupType: 'iframe', src, textHeader: slot });
	return `<div class="js-modal-content-select-field" data-slot="${slot}" ${attributes}>
		<label>${slot}<input class="js-input-title" name="${prefix}[${slot}]" readonly value="${title}"></label>
		<input type="hidden" class="js-input-value" name="${prefix}[${slot}]" value="${value}">
		<button type="button" data-button-action="select" data-modal-config='${config}'>Select ${slot}</button>
		</div>`;
}

const stateBindings = 'data-jcb-cascade-filters="country_id=row.country,campus_id=parent.campus" data-jcb-modal-filters="programme=form.programme"';

function addressRow(prefix, index, populated) {
	const name = prefix + '[addresses' + index + ']';
	const country = field(name, 'country', populated ? '1' : '', populated ? 'Namibia' : '', '');
	const state = field(name, 'state', populated ? '2' : '', populated ? 'Khomas' : '', stateBindings);
	const city = field(name, 'city', populated ? '3' : '', populated ? 'Windhoek' : '',
		'data-jcb-cascade-filters="state_id=row.state" data-jcb-modal-filters="programme=form.programme" data-jcb-unique-in-subform="true" data-jcb-modal-filter-visibility="hide_preset"');
	return `<tr class="group" data-base-name="addresses" data-group="addresses${index}"><td>${country}${state}${city}</td></tr>`;
}

const attrs = 'repeatable-element=".group" minimum="0" maximum="300"';
function parentRow(index) {
	const prefix = 'entry[groups][groups' + index + ']';
	const addresses = prefix + '[addresses]';
	return `<div class="group" data-base-name="groups" data-group="groups${index}">
		<label>Campus <input name="${prefix}[campus]" value="Campus ${index}"></label>
		<joomla-field-subform ${attrs} rows-container="tbody.rows" name="${addresses}">
		<table><tbody class="rows">${addressRow(addresses, 0, true)}</tbody></table>
		<template class="subform-repeatable-template-section">${addressRow(addresses, 'X', false)}</template>
		</joomla-field-subform></div>`;
}

const repeatableGroups = `<joomla-field-subform id="groups" ${attrs} name="entry[groups]">${parentRow(0)}${parentRow(1)}
<template class="subform-repeatable-template-section">${parentRow('X')}</template></joomla-field-subform>`;
const html = `<!doctype html><html><head>
<script>window.Joomla={getOptions:()=>'fixture_token',Text:{_:(_,fallback)=>fallback}}</script>
<script type="importmap">{"imports":{"joomla.dialog":"/dialog.js"}}</script>
<script type="module" src="/subform.js"></script><script type="module" src="/field.js"></script>
<script defer src="/features.js"></script>
</head><body><form><select multiple name="entry[programme][]"><option selected>0</option><option selected>A, B &amp; C</option></select>
${repeatableGroups}
${field('entry', 'standalone', '', '', 'data-jcb-modal-filters="programme=form.programme" data-jcb-unique-in-subform="true"')}
</form><form><input name="entry[programme]" value="Other form"></form></body></html>`;

async function fixture(markup = html, acceptStorage = true) {
	const page = await browser.newPage();
	const errors = [];
	const posts = [];
	page.on('pageerror', e => errors.push(e.message));
	await page.route('http://school.test/**', async route => {
		const url = new URL(route.request().url());
		if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: markup });
		if (scripts.has(url.pathname)) return route.fulfill({ contentType: 'text/javascript', body: readFileSync(scripts.get(url.pathname)) });
		if (url.searchParams.get('task') === 'modalcontext.store') {
			assert.equal(route.request().method(), 'POST');
			const post = new URLSearchParams(route.request().postData());
			assert.equal(post.get('fixture_token'), '1');
			const context = JSON.parse(post.get('jcb_modal'));
			posts.push(context);
			if (typeof acceptStorage === 'function') await acceptStorage();
			if (!acceptStorage) return route.fulfill({ status: 403, json: { success: false } });
			return route.fulfill({ json: { success: true, data: { opening: context.opening } } });
		}
		return route.fulfill({ contentType: 'text/html', body: '<p>Picker</p>' });
	});
	await page.goto('http://school.test/');
	await page.evaluate(() => {
		const groups = document.querySelector('#groups');
		if (!groups) return;
		const rows = groups.getRows().map(row => row.querySelector('joomla-field-subform'));
		rows[0].getRows()[0].dataset.test = 'saved';
		rows[1].getRows()[0].dataset.test = 'other';
		rows[0].addRow().dataset.test = 'new';
	});
	return { page, posts, errors };
}

function slot(page, row, field) {
	const parent = row ? page.locator('[data-test="' + row + '"]') : page;
	return parent.locator('[data-slot="' + field + '"]');
}

async function open(page, row, field) {
	const button = slot(page, row, field).getByRole('button', { name: 'Select ' + field });
	await button.focus();
	await page.keyboard.press('Enter');
	const url = new URL(await page.locator('joomla-dialog iframe').getAttribute('src'));
	assert.equal(url.searchParams.get('fixture_token'), '1');
	assert.equal(url.searchParams.get('layout'), 'modal');
	return url;
}

async function finish(page, key, title) {
	await page.frameLocator('joomla-dialog iframe').locator('p').evaluate((p, data) => {
		window.parent.postMessage(data, location.origin);
	}, key ? { messageType: 'joomla:content-select', id: key, title } : { messageType: 'joomla:cancel' });
	await page.waitForSelector('joomla-dialog', { state: 'detached' });
}

function context(url) {
	assert.equal(url.searchParams.has('filter_published'), false);
	assert.equal(url.searchParams.has('filter[programme]'), false);
	const result = JSON.parse(url.searchParams.get('jcb_modal'));
	assert.match(result.opening, /^[a-f0-9]{32}$/);
	return result;
}

test('native nested pickers resolve live bindings, gate and clear dependent fields, and retain other rows', async () => {
	const { page, errors } = await fixture();
	try {
		assert.equal(await slot(page, 'saved', 'city').locator('.js-input-value').inputValue(), '3');
		assert.equal(await slot(page, 'new', 'state').getByRole('button').isDisabled(), true);
		assert.equal(await slot(page, 'new', 'city').getByRole('button').isDisabled(), true);
		await open(page, 'new', 'country'); await finish(page, '1', 'Namibia');
		const state = context(await open(page, 'new', 'state'));
		assert.deepEqual(state.cascade, { country_id: '1', campus_id: 'Campus 0' });
		assert.deepEqual(state.presets, { published: '1', programme: ['0', 'A, B & C'] });
		await finish(page, '2', 'Khomas');
		const city = context(await open(page, 'new', 'city'));
		assert.deepEqual(city.exclude, ['3']);
		assert.deepEqual(city.cascade, { state_id: '2' });
		assert.equal(city.visibility, 'hide_preset');
		await finish(page, '4', 'Another city');
		await open(page, 'new', 'country'); await finish(page, '5', 'South Africa');
		for (const child of ['state', 'city']) {
			assert.equal(await slot(page, 'new', child).locator('.js-input-value').inputValue(), '');
			assert.equal(await slot(page, 'new', child).locator('.js-input-title').inputValue(), '');
		}
		assert.equal(await slot(page, 'new', 'city').getByRole('button').isDisabled(), true);
		assert.equal(context(await open(page, 'new', 'state')).cascade.country_id, '5');
		await finish(page);
		await page.locator('input[name="entry[groups][groups0][campus]"]').fill('Changed campus');
		assert.equal(await slot(page, 'saved', 'city').locator('.js-input-value').inputValue(), '');
		assert.equal(await slot(page, 'other', 'city').locator('.js-input-value').inputValue(), '3');
		await page.locator('select').selectOption([]);
		const standalone = context(await open(page, null, 'standalone'));
		assert.deepEqual(standalone.presets.programme, []);
		assert.deepEqual(standalone.exclude, []);
		await finish(page);
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('standalone pickers use configured row filters and clear dependents only in their form', async () => {
	const markup = html.replace('</form><form>', `
		<div data-test="address">
			${field('entry', 'country', '', '', '')}
			${field('entry', 'state', '', '', 'data-jcb-cascade-filters="country_id=row.country"')}
			${field('entry', 'city', '', '', 'data-jcb-cascade-filters="state_id=row.state" data-jcb-modal-filters="programme=row.programme"')}
		</div></form><form><input name="entry[country]" value="other-form-country">`);
	const { page, errors } = await fixture(markup);
	try {
		const state = slot(page, 'address', 'state');
		const city = slot(page, 'address', 'city');
		assert.equal(await state.getByRole('button').isDisabled(), true);
		assert.match(await state.locator('[aria-live]').innerText(), /First select country/);
		assert.equal(await city.getByRole('button').isDisabled(), true);
		await open(page, 'address', 'country'); await finish(page, '1', 'Namibia');
		assert.deepEqual(context(await open(page, 'address', 'state')).cascade, { country_id: '1' });
		await finish(page, '2', 'Khomas');
		const selection = context(await open(page, 'address', 'city'));
		assert.deepEqual(selection.cascade, { state_id: '2' });
		assert.deepEqual(selection.presets.programme, ['0', 'A, B & C']);
		assert.deepEqual(selection.exclude, []);
		await finish(page, '3', 'Windhoek');
		await open(page, 'address', 'country'); await finish(page, '5', 'South Africa');
		for (const dependent of [state, city]) {
			assert.equal(await dependent.locator('.js-input-value').inputValue(), '');
			assert.equal(await dependent.locator('.js-input-title').inputValue(), '');
		}
		assert.equal(await city.getByRole('button').isDisabled(), true);
		assert.deepEqual(context(await open(page, 'address', 'state')).cascade, { country_id: '5' });
		await finish(page);
		assert.equal(await slot(page, 'saved', 'city').locator('.js-input-value').inputValue(), '3');
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('a picker preceding its other prerequisite waits for the entire cascade to clear', async () => {
	const cityField = field('entry', 'city', '3', 'Windhoek', 'data-jcb-cascade-filters="country_id=row.country,state_id=row.state"')
		.replace('</div>', '<button type="button" data-button-action="create">Create city</button></div>');
	const markup = html.replace(repeatableGroups, `<div data-test="address">
		${field('entry', 'country', '1', 'Namibia', '')}
		${cityField}
		${field('entry', 'state', '2', 'Khomas', 'data-jcb-cascade-filters="country_id=row.country"')}
	</div>`);
	const { page, errors } = await fixture(markup);
	try {
		const city = slot(page, 'address', 'city');
		const select = city.getByRole('button', { name: 'Select city' });
		const create = city.getByRole('button', { name: 'Create city' });
		await open(page, 'address', 'country'); await finish(page, '5', 'South Africa');
		assert.equal(await slot(page, 'address', 'state').locator('.js-input-value').inputValue(), '');
		assert.equal(await city.locator('.js-input-value').inputValue(), '');
		assert.equal(await select.isDisabled(), true);
		assert.equal(await create.isDisabled(), true);
		assert.match(await city.locator('[aria-live]').innerText(), /First select state/);
		await open(page, 'address', 'state'); await finish(page, '6', 'Western Cape');
		assert.equal(await select.isEnabled(), true);
		assert.equal(await create.isEnabled(), true);
		assert.deepEqual(context(await open(page, 'address', 'city')).cascade, { country_id: '5', state_id: '6' });
		await finish(page);
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('standalone row bindings follow the compiled group levels', async () => {
	const binding = 'data-jcb-cascade-filters="state_id=row.state"';
	const markup = html.replace(repeatableGroups, '').replace('<script type="module" src="/subform.js"></script>', '')
		.replace('</form><form>', `
		<input name="entry[state]" value="form-state">
		<joomla-field-subform class="subform-repeatable" name="entry[address]" repeatable-element=".subform-repeatable-group">
			<div class="subform-repeatable-group" data-group="address0" data-test="address">
				<input name="entry[address][state]" value="address-state">
				${field('entry[address]', 'city', '', '', binding)}
			</div>
		</joomla-field-subform>
		<div class="subform-wrapper" data-test="office">
			${field('entry[office][details]', 'city', '', '', binding + ' data-jcb-source-levels="state_id:2"')}
		</div></form><form>`);
	const { page, errors } = await fixture(markup);
	try {
		assert.equal(await slot(page, 'address', 'city').getByRole('button').isEnabled(), true);
		assert.deepEqual(context(await open(page, 'address', 'city')).cascade, { state_id: 'address-state' });
		await finish(page);
		assert.deepEqual(context(await open(page, 'office', 'city')).cascade, { state_id: 'form-state' });
		await finish(page);
		await page.locator('input[name="entry[address][state]"]').evaluate(el => el.remove());
		const city = slot(page, 'address', 'city');
		await city.getByRole('button').click();
		assert.equal(await page.locator('joomla-dialog').count(), 0);
		assert.match(await city.locator('[aria-live]').innerText(), /row\.state/);
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('oversized GUID exclusions POST once and resume the native modal with a short handle', async () => {
	const { page, posts, errors } = await fixture();
	try {
		await page.evaluate(() => {
			const owner = document.querySelector('[data-test="new"]').closest('joomla-field-subform');
			for (let i = 0; i < 52; i++) {
				const row = owner.addRow();
				row.querySelector('[data-slot="city"] .js-input-value').value = '00000000-0000-4000-8000-' + String(i).padStart(12, '0');
			}
		});
		const url = await open(page, 'saved', 'city');
		assert.equal(posts.length, 1);
		assert.equal(posts[0].exclude.length, 52);
		assert.equal(new Set(posts[0].exclude).size, 52);
		assert.equal(url.searchParams.get('jcb_modal_opening'), posts[0].opening);
		assert.equal(url.searchParams.has('jcb_modal'), false);
		assert.deepEqual(posts[0].cascade, { state_id: '2' });
		await finish(page);
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('missing and circular bindings gate the actions while retaining saved keys', async () => {
	const markup = html.replaceAll('data-slot="country"', 'data-slot="country" data-jcb-cascade-filters="state_id=row.state"')
		.replace('data-jcb-modal-filters="programme=form.programme" data-jcb-unique-in-subform="true">',
			'data-jcb-modal-filters="programme=form.missing" data-jcb-unique-in-subform="true">');
	const { page, errors } = await fixture(markup);
	try {
		for (const name of ['country', 'state', 'city']) {
			const control = slot(page, 'saved', name);
			assert.equal(await control.getByRole('button').isDisabled(), true);
			assert.notEqual(await control.locator('.js-input-value').inputValue(), '');
		}
		const standalone = slot(page, null, 'standalone');
		assert.equal(await standalone.getByRole('button').isDisabled(), true);
		assert.match(await standalone.locator('[aria-live]').innerText(), /form\.missing/);
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('row and parent bindings traverse single-valued groups without crossing into cousin groups', async () => {
	const prefix = 'entry[groups][groups0][geography][addresses][addresses0][details]';
	const state = field(prefix, 'state', '2', 'Khomas', stateBindings);
	const markup = html
		.replace(/(\[groups[0-9X]+\])\[addresses\]/g, '$1[geography][addresses]')
		.replace(/(\[addresses[0-9X]+\])\[state\]/g, '$1[details][state]')
		.replace('name="entry[groups][groups0][campus]"',
			'name="entry[groups][groups0][geography][campus]"')
		// The enclosing repeatable row registers Joomla's web component. Give
		// the static wrapper a template so the core constructor can upgrade it.
		.replace(state, `<joomla-field-subform ${attrs} name="${prefix}">
			<div class="group" data-group="details0"><input name="${prefix}[country]" value="local">${state}</div>
			<template class="subform-repeatable-template-section"><div></div></template>
		</joomla-field-subform>`)
		.replace('</body>', `<script>
			for (const field of document.querySelectorAll('[data-slot="state"]')) {
				const inner = field.querySelector('.js-input-value').name.includes('[groups0]');
				field.dataset.jcbSourceLevels = inner ? 'country_id:0,campus_id:0' : 'country_id:1,campus_id:1';
			}
		</script></body>`);
	const { page, errors } = await fixture(markup);
	try {
		const local = context(await open(page, 'saved', 'state'));
		assert.deepEqual(local.cascade, { country_id: 'local', campus_id: 'Campus 0' });
		await finish(page);
		const inherited = context(await open(page, 'other', 'state'));
		assert.deepEqual(inherited.cascade, { country_id: '1', campus_id: 'Campus 1' });
		await finish(page);
		// If access removes the nearer source, its same-named row-level input
		// must not silently broaden the filter.
		await page.locator('input[name$="[details][country]"]').evaluate(el => el.remove());
		await slot(page, 'saved', 'state').getByRole('button').click();
		assert.equal(await page.locator('joomla-dialog').count(), 0);
		assert.match(await slot(page, 'saved', 'state').locator('[aria-live]').innerText(), /row\.country/);
		// City is at row level and must not inherit the nested details.state.
		assert.equal(await slot(page, 'saved', 'city').getByRole('button').isDisabled(), true);
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('failed context storage leaves the dialog closed and allows retry', async () => {
	const { page, posts, errors } = await fixture(html, false);
	try {
		await page.evaluate(() => {
			const select = document.querySelector('select');
			select.add(new Option('Long value', 'a'.repeat(1900), true, true));
		});
		const field = slot(page, null, 'standalone');
		for (let attempt = 1; attempt <= 2; attempt++) {
			const response = page.waitForResponse(res => new URL(res.url()).searchParams.get('task') === 'modalcontext.store');
			await field.getByRole('button').click();
			assert.equal((await response).status(), 403);
			await field.getByText('Could not open the filtered list. Please try again.').waitFor();
			assert.equal(await page.locator('joomla-dialog').count(), 0);
			assert.equal(posts.length, attempt);
		}
		assert.deepEqual(errors, []);
	} finally { await page.close(); }
});

test('a late POST completion cannot open a second picker after another activation', async () => {
	let release;
	const hold = new Promise(resolve => { release = resolve; });
	const { page, errors } = await fixture(html, () => hold);
	try {
		await page.evaluate(() => document.querySelector('select').add(new Option('Long', 'x'.repeat(1900), true, true)));
		const started = page.waitForRequest(req => new URL(req.url()).searchParams.get('task') === 'modalcontext.store');
		await slot(page, null, 'standalone').getByRole('button').click();
		await started;
		const country = await open(page, 'new', 'country');
		assert.equal(country.searchParams.get('view'), 'country');
		const completed = page.waitForResponse(res => new URL(res.url()).searchParams.get('task') === 'modalcontext.store');
		release();
		await (await completed).finished();
		// Drain the completed fetch's promise callbacks and the next frame.
		await page.evaluate(() => new Promise(requestAnimationFrame));
		assert.equal(await page.locator('joomla-dialog').count(), 1);
		await finish(page);
		assert.equal(await page.locator('joomla-dialog').count(), 0);
		assert.deepEqual(errors, []);
	} finally {
		release();
		await page.close();
	}
});
