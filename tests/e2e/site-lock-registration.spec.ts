import type { APIRequestContext } from '@playwright/test';
import { test, expect, wpCli } from './fixtures';

/**
 * WordPress's own registration form on a site locked to visitors.
 */
test.describe('WordPress registration on a locked site', () => {
  const LOCK = 'lock_complete_site';
  const LOCK_WP_LOGIN = 'lock_wplogin';
  const ALLOW_REGISTER = 'lock_complete_site_allow_register';

  function setOptions(on: string[]): void {
    const calls = [LOCK, LOCK_WP_LOGIN, ALLOW_REGISTER]
      .map((option) => `wpum_update_option("${option}", ${on.includes(option)});`)
      .join(' ');
    wpCli(`eval '${calls}'`);
  }

  // Each way of asking wp-login.php to register an account.
  const routes: { name: string; url: string; body: Record<string, string> }[] = [
    { name: 'register', url: '/wp-login.php?action=register', body: {} },
    { name: 'override', url: '/wp-login.php?action=register&wpum_override=1', body: {} },
    // WordPress lets the body's action win over the URL's.
    { name: 'body', url: '/wp-login.php?action=lostpassword', body: { action: 'register', log: 'x' } },
  ];

  async function register(request: APIRequestContext, route: (typeof routes)[number]) {
    const login = `locked_${route.name}_${Date.now()}`;
    const response = await request.post(route.url, {
      form: {
        user_login: login,
        user_email: `${login}@example.com`,
        'wp-submit': 'Register',
        ...route.body,
      },
      maxRedirects: 0,
    });

    return {
      location: response.headers()['location'] || '',
      accounts: wpCli(`user list --login=${login} --format=count`).trim(),
    };
  }

  test.beforeAll(() => {
    wpCli('option update users_can_register 1');
  });

  test.afterAll(() => {
    setOptions([]);
  });

  for (const options of [[LOCK], [LOCK, LOCK_WP_LOGIN]]) {
    test(`no account can be created with ${options.join(' and ')} on`, async ({ request, loginPage }) => {
      setOptions(options);

      for (const route of routes) {
        const { location, accounts } = await register(request, route);

        expect(accounts, route.name).toBe('0');
        expect(location, route.name).toContain(loginPage);
      }
    });
  }

  test('the form still works when site registration is allowed', async ({ request }) => {
    setOptions([LOCK, ALLOW_REGISTER]);

    const { location, accounts } = await register(request, routes[0]);

    expect(accounts).toBe('1');
    expect(location).toContain('checkemail=registered');
  });
});
