import type { Page } from '@playwright/test';
import { test, expect, wpAdminLogin, wpCli } from './fixtures';

test.describe('User Roles Multiselect', () => {
  test.beforeEach(async ({ page }) => {
    // Enable multiple user roles setting
    wpCli('eval \'wpum_update_option("allow_multiple_user_roles", true);\'');
    await wpAdminLogin(page);
  });

  test.afterEach(() => {
    // Reset the setting
    try {
      wpCli('eval \'wpum_update_option("allow_multiple_user_roles", false);\'');
    } catch {
      // ignore
    }
  });

  test('multiselect role field is visible near the role area', async ({ page }) => {
    // Create a test user to edit
    let userId = '';
    try {
      userId = wpCli('user get testuser_roles --field=ID').trim();
    } catch {
      wpCli('user create testuser_roles testuser_roles@example.com --user_pass=password123 --role=subscriber');
      userId = wpCli('user get testuser_roles --field=ID').trim();
    }

    await page.goto(`/wp-admin/user-edit.php?user_id=${userId}`);
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    // Wait for Carbon Fields to render (React-based, needs time)
    await page.waitForTimeout(3000);

    // The WPUM multiple roles multiselect should be present
    const multiselect = page.locator('.wpum-multiple-user-roles');
    await expect(multiselect).toBeVisible({ timeout: 10000 });

    // The multiselect row should be inside the main Name table (after username),
    // not in the separate CF container table.
    const userLoginRow = page.locator('.user-user-login-wrap');
    if (await userLoginRow.count() > 0) {
      // Both rows should share the same parent table.
      const mainTable = userLoginRow.locator('xpath=ancestor::table[contains(@class,"form-table")]');
      const rolesInMainTable = mainTable.locator('.wpum-multiple-user-roles');
      await expect(rolesInMainTable).toBeVisible({ timeout: 5000 });
    }

    // The Role label should be visible in the <th> of the multiselect row.
    const roleRow = multiselect.locator('xpath=ancestor::tr');
    const roleLabel = roleRow.locator('th label');
    await expect(roleLabel).toBeVisible({ timeout: 5000 });
    await expect(roleLabel).toHaveText('Role');

    // The WordPress default role dropdown should be hidden
    const wpRoleWrap = page.locator('.user-role-wrap');
    if (await wpRoleWrap.count() > 0) {
      await expect(wpRoleWrap).toBeHidden();
    }
  });

  test('multiselect role field is interactive', async ({ page }) => {
    let userId = '';
    try {
      userId = wpCli('user get testuser_roles --field=ID').trim();
    } catch {
      wpCli('user create testuser_roles testuser_roles@example.com --user_pass=password123 --role=subscriber');
      userId = wpCli('user get testuser_roles --field=ID').trim();
    }

    await page.goto(`/wp-admin/user-edit.php?user_id=${userId}`);
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
    await page.waitForTimeout(3000);

    const multiselect = page.locator('.wpum-multiple-user-roles');
    await expect(multiselect).toBeVisible({ timeout: 10000 });

    // Find the CF react-select control and click it
    const cfSelect = multiselect.locator('.cf-select__control, .cf-multiselect__control, [class*="select__control"]').first();
    await expect(cfSelect).toBeVisible({ timeout: 5000 });
    await cfSelect.click();

    // After clicking, a dropdown menu should appear (react-select renders a menu)
    const dropdownMenu = page.locator(
      '.cf-select__menu, .cf-multiselect__menu, ' +
      '[class*="select__menu"], [class*="menu-list"]'
    );
    const menuVisible = await dropdownMenu.first().isVisible({ timeout: 3000 }).catch(() => false);

    // If the dropdown didn't open via the control, try clicking the container
    if (!menuVisible) {
      await multiselect.click();
      await page.waitForTimeout(500);
    }

    // Verify the field contains role text (not empty/broken)
    const fieldContent = await multiselect.textContent();
    const hasRoleText = fieldContent?.toLowerCase().includes('subscriber') ||
                        fieldContent?.toLowerCase().includes('administrator') ||
                        fieldContent?.toLowerCase().includes('editor');

    expect(hasRoleText).toBeTruthy();
  });

  // Carbon Fields compacts its fields into one input, so this is the name the browser posts.
  const rolesInput = 'input[name="carbon_fields_compact_input[_wpum_user_roles]"]';

  async function addRole(page: Page, label: string) {
    const multiselect = page.locator('.wpum-multiple-user-roles');
    await expect(multiselect).toBeVisible({ timeout: 10000 });

    await multiselect.locator('.cf-multiselect__control').click();
    await page.keyboard.type(label);
    await expect(page.locator('.cf-multiselect__option', { hasText: label }).first()).toBeVisible({ timeout: 5000 });
    await page.keyboard.press('Enter');
    await expect(page.locator(rolesInput)).toHaveValue(new RegExp(label.toLowerCase()), { timeout: 5000 });
  }

  test('roles added on Edit User are saved', async ({ page }) => {
    const login = `roles_edit_${Date.now()}`;
    wpCli(`user create ${login} ${login}@example.com --user_pass=password123 --role=subscriber`);
    const userId = wpCli(`user get ${login} --field=ID`).trim();

    await page.goto(`/wp-admin/user-edit.php?user_id=${userId}`);
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    await addRole(page, 'Editor');

    await page.locator('#submit').click();
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    const roles = wpCli(`user get ${login} --field=roles`).trim();
    expect(roles).toContain('subscriber');
    expect(roles).toContain('editor');
  });

  test('roles changed elsewhere are shown, and saving the profile keeps them', async ({ page }) => {
    const login = `roles_stale_${Date.now()}`;
    wpCli(`user create ${login} ${login}@example.com --user_pass=password123 --role=subscriber`);
    const userId = wpCli(`user get ${login} --field=ID`).trim();

    await page.goto(`/wp-admin/user-edit.php?user_id=${userId}`);
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
    await addRole(page, 'Editor');
    await page.locator('#submit').click();
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    // Change the role outside the profile screen, as a bulk action or another plugin would.
    wpCli(`user set-role ${login} author`);

    await page.goto(`/wp-admin/user-edit.php?user_id=${userId}`);
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});
    await expect(page.locator('.wpum-multiple-user-roles')).toBeVisible({ timeout: 10000 });
    await expect(page.locator(rolesInput)).toHaveValue('author', { timeout: 5000 });

    await page.locator('#submit').click();
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    expect(wpCli(`user get ${login} --field=roles`).trim()).toBe('author');
  });

  test('roles chosen on Add New User are saved', async ({ page }) => {
    const login = `roles_new_${Date.now()}`;

    await page.goto('/wp-admin/user-new.php');
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    await page.locator('#user_login').fill(login);
    await page.locator('#email').fill(`${login}@example.com`);

    await addRole(page, 'Author');
    await addRole(page, 'Editor');

    await page.locator('#createusersub').click();
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    const roles = wpCli(`user get ${login} --field=roles`).trim();
    expect(roles).toContain('author');
    expect(roles).toContain('editor');
    expect(roles).not.toContain('subscriber');
  });

  test('roles posted with a wp-login.php request are ignored', async ({ page }) => {
    const signup = `roles_signup_${Date.now()}`;
    const member = `roles_member_${Date.now()}`;
    wpCli('option update users_can_register 1');
    wpCli(`user create ${member} ${member}@example.com --user_pass=password123 --role=subscriber`);

    // page.request sends the administrator's cookies, but these forms have no nonce.
    await page.request.post('/wp-login.php?action=register', {
      form: {
        user_login: signup,
        user_email: `${signup}@example.com`,
        'carbon_fields_compact_input[_wpum_user_roles]': 'administrator',
      },
    });
    await page.request.post('/wp-login.php?action=lostpassword', {
      form: {
        user_login: member,
        'carbon_fields_compact_input[_wpum_user_roles]': 'administrator',
      },
    });

    // The key shows the lost password request reached the user, so the role check means something.
    expect(wpCli(`user get ${member} --field=user_activation_key`).trim()).not.toBe('');
    expect(wpCli(`user get ${member} --field=roles`).trim()).toBe('subscriber');
    expect(wpCli(`user get ${signup} --field=roles`).trim()).not.toContain('administrator');
  });

  test('someone below an administrator cannot post a role above their own', async ({ page }) => {
    const stamp = Date.now();
    const manager = `roles_manager_${stamp}`;
    const member = `roles_managed_${stamp}`;
    const role = `e2e_manager_${stamp}`;

    try {
      wpCli(`role create ${role} "E2E Manager"`);
      wpCli(`cap add ${role} read list_users edit_users promote_users`);
      wpCli(`user create ${manager} ${manager}@example.com --user_pass=password123 --role=${role}`);
      wpCli(`user create ${member} ${member}@example.com --user_pass=password123 --role=${role}`);
      const userId = wpCli(`user get ${member} --field=ID`).trim();

      await page.context().clearCookies();
      await wpAdminLogin(page, manager, 'password123');
      await page.goto(`/wp-admin/user-edit.php?user_id=${userId}`);
      await expect(page.locator('#your-profile')).toBeVisible();

      // Carbon Fields only shows the field to administrators, so add it to the form, which has a valid nonce.
      await page.locator('#your-profile').evaluate((form, value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'carbon_fields_compact_input[_wpum_user_roles]';
        input.value = value;
        form.appendChild(input);
      }, `${role}|subscriber|administrator`);
      await page.locator('#submit').click();
      await expect(page.locator('#message')).toBeVisible({ timeout: 15000 });

      // Subscriber shows the posted roles were read.
      const roles = wpCli(`user get ${member} --field=roles`).trim();
      expect(roles).toContain(role);
      expect(roles).toContain('subscriber');
      expect(roles).not.toContain('administrator');
    } finally {
      wpCli(`role delete ${role}`);
    }
  });

  test('WP role dropdown shows normally when multiple roles disabled', async ({ page }) => {
    wpCli('eval \'wpum_update_option("allow_multiple_user_roles", false);\'');

    let userId = '';
    try {
      userId = wpCli('user get testuser_roles --field=ID').trim();
    } catch {
      wpCli('user create testuser_roles testuser_roles@example.com --user_pass=password123 --role=subscriber');
      userId = wpCli('user get testuser_roles --field=ID').trim();
    }

    await page.goto(`/wp-admin/user-edit.php?user_id=${userId}`);
    await page.waitForLoadState('networkidle', { timeout: 15000 }).catch(() => {});

    // The default WP role dropdown should be visible
    const wpRoleWrap = page.locator('.user-role-wrap');
    if (await wpRoleWrap.count() > 0) {
      await expect(wpRoleWrap).toBeVisible();
    }

    // The WPUM multiselect should NOT be present
    const multiselect = page.locator('.wpum-multiple-user-roles');
    await expect(multiselect).toHaveCount(0, { timeout: 3000 });
  });
});
