import { test, expect, wpAdminLogin, wpCli } from './fixtures';
import type { Page } from '@playwright/test';

/**
 * Smoke tests for the four Vue admin screens built into dist/: Emails, Custom
 * Fields, Registration Forms and Roles. Each one must render its list without
 * a JavaScript error, load its data over AJAX where it does, and sanitize the
 * HTML it prints.
 */

const GROUP_NAME = 'E2E Sanitize Group';

/**
 * Collect uncaught exceptions and console errors for the page.
 */
function collectErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));
  page.on('console', (msg) => {
    if (msg.type() !== 'error') {
      return;
    }
    const text = msg.text();
    // Network noise, not script errors.
    if (text.includes('favicon') || text.includes('Failed to load resource') || text.includes('net::ERR_')) {
      return;
    }
    errors.push(`console: ${text}`);
  });
  return errors;
}

function deleteE2EGroups(): void {
  wpCli(`eval 'global $wpdb; $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wpum_fieldsgroups WHERE name = %s", "${GROUP_NAME}" ) ); foreach ( $ids as $id ) { WPUM()->fields_groups->delete( (int) $id ); }'`);
}

test.describe('Vue admin screens', () => {
  test.beforeEach(async ({ page }) => {
    wpCli('eval \'wpum_update_option("roles_editor", true);\'');
    await wpAdminLogin(page);
  });

  test('Emails list renders', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/wp-admin/users.php?page=wpum-emails');

    const rows = page.locator('table.wp-list-table tbody tr');
    await expect(rows.first()).toBeVisible({ timeout: 15000 });
    expect(await rows.count()).toBeGreaterThan(0);
    // Column headings go through sanitize-html.
    await expect(page.locator('table.wp-list-table thead th.column-primary')).not.toBeEmpty();

    expect(errors, errors.join('\n')).toHaveLength(0);
  });

  test.describe('Custom Fields', () => {
    test.beforeEach(() => {
      deleteE2EGroups();
      // Inserted straight into the table so the description reaches the
      // screen as written: the strong tag is allowed, the img tag is not.
      wpCli(`eval 'WPUM()->fields_groups->insert( array( "name" => "${GROUP_NAME}", "description" => "<strong>Kept</strong><img src=\\"data:,x\\">" ) );'`);
    });

    test.afterEach(() => {
      try {
        deleteE2EGroups();
      } catch {
        // ignore
      }
    });

    test('lists field groups, sanitizes descriptions and loads fields', async ({ page }) => {
      const errors = collectErrors(page);
      await page.goto('/wp-admin/users.php?page=wpum-custom-fields');

      const groupRow = page.locator('.wpum-fields-groups-table tbody tr', { hasText: GROUP_NAME });
      await expect(groupRow).toBeVisible({ timeout: 15000 });

      // The description is printed with v-html after sanitize-html.
      await expect(groupRow.locator('strong', { hasText: 'Kept' })).toBeVisible();
      await expect(groupRow.locator('img')).toHaveCount(0);

      // Opening the primary group loads its fields over AJAX (axios and qs).
      const primaryRow = page.locator('.wpum-fields-groups-table tbody tr', { hasText: 'Primary fields' });
      await primaryRow.locator('button', { hasText: 'Customize fields' }).click();
      await expect(page.locator('.wpum-fields-groups-table tbody tr', { hasText: 'Email' }).first()).toBeVisible({ timeout: 15000 });

      expect(errors, errors.join('\n')).toHaveLength(0);
    });
  });

  test('Registration Forms list loads the default form', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/wp-admin/users.php?page=wpum-registration-forms');

    // The list is fetched over AJAX after the screen mounts.
    await expect(page.locator('.wpum-registration-forms-table tbody tr', { hasText: 'Default registration form' })).toBeVisible({ timeout: 15000 });

    expect(errors, errors.join('\n')).toHaveLength(0);
  });

  test('Roles list loads and a role opens', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/wp-admin/users.php?page=wpum-roles');

    // The list is fetched over AJAX after the screen mounts.
    const row = page.locator('.wpum-roles-table tbody tr', { has: page.locator('td', { hasText: /^\s*editor\s*$/ }) });
    await expect(row).toBeVisible({ timeout: 15000 });

    // Opening a role loads its capabilities over AJAX (axios and qs).
    await row.locator('button', { hasText: 'Edit Capabilities' }).click();
    await expect(page.locator('tr.group-role-caps').first()).toBeVisible({ timeout: 15000 });

    expect(errors, errors.join('\n')).toHaveLength(0);
  });
});
