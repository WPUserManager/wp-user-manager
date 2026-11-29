import { test, expect, wpAdminLogin } from './fixtures';

/**
 * Front-end conditional logic: fieldsets with a `data-condition` attribute are
 * shown or hidden as the fields their rules point at change.
 *
 * The rule checks run in the browser against WordPress's own jQuery, so these
 * tests also make sure they don't use jQuery APIs that jQuery Migrate reports
 * as deprecated (and that jQuery 4 removes).
 *
 * Conditional fields normally come from the Custom Fields addon. The script
 * only reads the markup, so the tests add a trigger text field, a trigger
 * checkbox list and the conditional fieldsets to the account form before the
 * page's scripts run.
 */

type Rule = { field: string; condition: string; value: string };

function conditional(id: string, rule: Rule): string {
  const condition = JSON.stringify([[rule]]).replace(/"/g, '&quot;');
  return `<fieldset id="${id}" data-condition="${condition}"><label>${id}</label><input type="text" name="${id}_input"></fieldset>`;
}

const FIXTURE = [
  '<fieldset><input type="text" name="e2e_text" value=""></fieldset>',
  '<fieldset>',
  '<input type="checkbox" name="e2e_checks[]" value="red">',
  '<input type="checkbox" name="e2e_checks[]" value="blue">',
  '</fieldset>',
  conditional('e2e-text-has-value', { field: 'e2e_text', condition: 'has_value', value: '' }),
  conditional('e2e-text-contains', { field: 'e2e_text', condition: 'value_contains', value: 'foo' }),
  conditional('e2e-checks-has-value', { field: 'e2e_checks', condition: 'has_value', value: '' }),
  conditional('e2e-checks-no-value', { field: 'e2e_checks', condition: 'has_no_value', value: '' }),
  conditional('e2e-checks-equals', { field: 'e2e_checks', condition: 'value_equals', value: 'blue' }),
  conditional('e2e-checks-not-equals', { field: 'e2e_checks', condition: 'value_not_equals', value: 'blue' }),
].join('');

test.describe('Conditional logic on the account form', () => {
  let migrateWarnings: string[] = [];

  test.beforeEach(async ({ page, accountPage }) => {
    migrateWarnings = [];
    page.on('console', (message) => {
      if (message.text().includes('JQMIGRATE')) {
        migrateWarnings.push(message.text());
      }
    });

    await wpAdminLogin(page, 'testuser_login', 'TestPass123!');

    await page.route(`**${accountPage}`, async (route) => {
      if (route.request().resourceType() !== 'document') {
        return route.continue();
      }

      const response = await route.fetch();
      const body = (await response.text()).replace(
        /(<form[^>]*id="wpum-submit-account-form"[^>]*>)/,
        `$1${FIXTURE}`
      );
      await route.fulfill({ response, body });
    });

    await page.goto(accountPage);
    await expect(page.locator('input[name="e2e_text"]')).toBeAttached({ timeout: 10000 });
  });

  test('text field rules follow the typed value', async ({ page }) => {
    const hasValue = page.locator('#e2e-text-has-value');
    const contains = page.locator('#e2e-text-contains');
    const text = page.locator('input[name="e2e_text"]');

    await expect(hasValue).toBeHidden();
    await expect(contains).toBeHidden();

    // Whitespace alone is not a value.
    await text.fill('   ');
    await expect(hasValue).toBeHidden();

    await text.fill('bar');
    await expect(hasValue).toBeVisible();
    await expect(contains).toBeHidden();

    await text.fill('a FOOd');
    await expect(contains).toBeVisible();

    await text.fill('');
    await expect(hasValue).toBeHidden();
    await expect(contains).toBeHidden();
  });

  test('checkbox list rules follow the checked boxes', async ({ page }) => {
    const hasValue = page.locator('#e2e-checks-has-value');
    const noValue = page.locator('#e2e-checks-no-value');
    const equals = page.locator('#e2e-checks-equals');
    const notEquals = page.locator('#e2e-checks-not-equals');
    const red = page.locator('input[name="e2e_checks[]"][value="red"]');
    const blue = page.locator('input[name="e2e_checks[]"][value="blue"]');

    await expect(hasValue).toBeHidden();
    await expect(noValue).toBeVisible();
    await expect(equals).toBeHidden();
    await expect(notEquals).toBeVisible();

    await red.check();
    await expect(hasValue).toBeVisible();
    await expect(noValue).toBeHidden();
    await expect(equals).toBeHidden();
    await expect(notEquals).toBeVisible();

    await blue.check();
    await expect(equals).toBeVisible();
    await expect(notEquals).toBeHidden();

    await red.uncheck();
    await blue.uncheck();
    await expect(hasValue).toBeHidden();
    await expect(noValue).toBeVisible();
  });

  test('rule checks use no jQuery APIs that jQuery Migrate reports', async ({ page }) => {
    // The console check means nothing unless jQuery Migrate is on the page.
    const migrateVersion = await page.evaluate(() => (window as any).jQuery?.migrateVersion);
    expect(migrateVersion).toBeTruthy();

    await page.locator('input[name="e2e_text"]').fill('foo');
    await page.locator('input[name="e2e_checks[]"][value="blue"]').check();
    await expect(page.locator('#e2e-checks-equals')).toBeVisible();

    const reported = migrateWarnings.filter((text) => /isArray|trim/.test(text));
    expect(reported).toEqual([]);
  });
});
