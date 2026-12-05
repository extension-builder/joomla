/** Exercise two real repeatable rows against an installed Demo and its generated picker. */
const { chromium, expect } = require('../gui/node_modules/@playwright/test');

async function verify(base, username, password) {
	if (process.env.JCB_DISPOSABLE_TEST !== '1' || !/^http:\/\/127\.0\.0\.1:\d+$/.test(base)) {
		throw new Error('The installed picker browser test requires the disposable loopback CMS.');
	}

	const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE });
	try {
		const page = await browser.newPage();
		await page.goto(base + '/index.php?option=com_users&view=login');
		const login = page.locator('form').filter({ has: page.locator('input[name="password"]') }).first();
		await login.locator('input[name="username"]').fill(username);
		await login.locator('input[name="password"]').fill(password);
		await login.locator('[type="submit"]').click();
		await page.goto(base + '/index.php?option=com_demo&task=look.add');
		await page.getByRole('tab', { name: 'Addresses', exact: true }).click();

		const addresses = page.locator('joomla-field-subform[name="jform[addresses]"]');
		const rows = addresses.locator('.subform-repeatable-group');
		await addresses.locator('.group-add').first().click();
		await addresses.locator('.group-add').first().click();
		await expect(rows).toHaveCount(2);
		const field = (index, name) => rows.nth(index).locator('[data-jcb-picker="look.addresses.' + name + '"]');
		const dialog = page.frameLocator('joomla-dialog iframe');

		async function select(index, name, title, excludedTitle) {
			const control = field(index, name);
			await control.locator('[data-button-action="select"]').click();
			const choices = dialog.locator('[data-content-select]');
			await expect(choices.first()).toBeVisible();
			if (excludedTitle) {
				await expect(choices.filter({ hasText: excludedTitle })).toHaveCount(0);
			}
			await dialog.getByText(title, { exact: true }).click();
			await expect(control.locator('.js-input-title')).toHaveValue(title);
			await expect(control.locator('.js-input-value')).toHaveValue(/^[a-f\d-]{36}$/);
		}

		await expect(field(0, 'country')).toHaveAttribute('data-jcb-unique-in-subform', 'true');
		await select(0, 'country', 'Namibia');
		await select(0, 'state', 'Khomas', 'Wetern Cape');
		await select(1, 'country', 'South Africa', 'Namibia');
		await select(1, 'state', 'Wetern Cape', 'Khomas');
		await expect(field(0, 'state').locator('.js-input-title')).toHaveValue('Khomas');
		await expect(field(1, 'country').locator('[data-button-action="edit"]')).toHaveCount(0);
		const editable = field(1, 'state');
		await editable.locator('[data-button-action="edit"]').click();
		await expect(dialog.locator('[name="jform[name]"]')).toHaveValue('Wetern Cape');
		await dialog.locator('[name="pickerCancel"]').click();
		await expect(page.locator('joomla-dialog iframe')).toHaveCount(0);
		await expect(editable.locator('.js-input-title')).toHaveValue('Wetern Cape');
		console.log('Two site subform rows selected unique GUIDs, filtered their States by Country, and cancelled a promoted edit.');
	} finally {
		await browser.close();
	}
}

verify(...process.argv.slice(2)).catch(error => {
	console.error(error);
	process.exitCode = 1;
});
