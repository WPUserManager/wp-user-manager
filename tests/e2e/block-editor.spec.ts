import { test, expect, wpAdminLogin } from './fixtures';

/**
 * The WPUM blocks bundle registers every block in one script. A block whose
 * addon isn't active must not throw, or the blocks and the category icon set
 * after it never register. The test site runs core only, with no addons.
 */
test.describe('Block editor', () => {
  test('WPUM blocks script loads without errors when no addons are active', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => {
      errors.push(`${error.message}\n${error.stack || ''}`);
    });

    await wpAdminLogin(page);
    await page.goto('/wp-admin/post-new.php');

    await page.waitForFunction(
      () => !!(window as any).wp?.blocks?.getBlockType?.('wpum/login-form'),
      null,
      { timeout: 30000 }
    );

    const wpumErrors = errors.filter((e) => e.includes('wpum-blocks'));
    expect(wpumErrors, wpumErrors.join('\n\n')).toEqual([]);

    const state = await page.evaluate(() => {
      const blocks = (window as any).wp.blocks;
      const category = blocks.getCategories().find((c: any) => c.slug === 'wpum');
      return {
        categoryIcon: !!category?.icon,
        userDirectory: !!blocks.getBlockType('wpum/user-directory'),
        likeButton: !!blocks.getBlockType('wpum/like-button'),
        socialLogin: !!blocks.getBlockType('wpum/social-login-buttons'),
        privateContent: !!blocks.getBlockType('wpum/private-content'),
      };
    });

    // Set by the last statement in the bundle, so only when nothing threw before it.
    expect(state.categoryIcon).toBe(true);
    expect(state.userDirectory).toBe(true);

    // Addon blocks stay unregistered while their addon is inactive.
    expect(state.likeButton).toBe(false);
    expect(state.socialLogin).toBe(false);
    expect(state.privateContent).toBe(false);
  });
});
