// @ts-check
'use strict';

const { test, expect } = require('@playwright/test');
const { openView } = require('../helpers/jcb');
const path = process.env.JCB_LANGUAGE_TRANSLATION_FIXTURES;

if (!path) {
	throw new Error('Run the disposable GUI harness to seed language translation fixtures.');
}

const fixtures = JSON.parse(require('node:fs').readFileSync(path, 'utf8'));

test('an existing translation source remains locked in the administrator', async ({ page }) => {
	const source = fixtures.sources.translated;
	await openView(page, 'language_translations', '&' + new URLSearchParams({
		'filter[search]': fixtures.prefix,
		'filter[extension]': '',
		'filter[translated]': '',
		'filter[not_translated]': '',
		'list[limit]': '20',
		limitstart: '0'
	}));
	await page.getByRole('link', { name: source, exact: true }).click();
	const field = page.getByRole('textbox', { name: 'Source String' });
	await expect(field, 'the edit form shows the stored source').toHaveValue(source);
	await expect(field, 'only API creation enables this field').toBeDisabled();
	await expect(field).toHaveJSProperty('readOnly', true);
	await page.getByRole('button', { name: 'Close', exact: true }).click();
	await expect(page.locator('#language_translationList')).toBeVisible();
});
