import { expect, test, type Page, type Route } from '@playwright/test';

type MockEnvelope = {
  status?: number;
  body: unknown;
};

type ApiOverride = (method: string, path: string) => MockEnvelope | null;

function apiOk(data: unknown, status = 200): MockEnvelope {
  return {
    status,
    body: {
      ok: true,
      data,
    },
  };
}

function apiError(status: number, code: string, message: string): MockEnvelope {
  return {
    status,
    body: {
      ok: false,
      error: {
        code,
        message,
      },
    },
  };
}

function defaultApiResponse(method: string, path: string): MockEnvelope {
  if (path === '/api/me' && method === 'GET') {
    return apiOk({
      profile: {
        id: 1,
        display_name: 'Ismenos User',
        timezone: 'UTC',
        daily_target_ml: 2000,
        preferred_unit: 'ml',
        theme: 'system',
      },
    });
  }

  if (path === '/api/me' && method === 'PATCH') {
    return apiOk({
      profile: {
        id: 1,
        display_name: 'Saved User',
        timezone: 'UTC',
        daily_target_ml: 2000,
        preferred_unit: 'ml',
        theme: 'system',
      },
    });
  }

  if (path === '/api/today' || path === '/api/history' || path === '/api/stats/weekly') {
    const today = {
      profile: {
        id: 1,
        display_name: 'Ismenos User',
        timezone: 'UTC',
        daily_target_ml: 2000,
        preferred_unit: 'ml',
        theme: 'system',
      },
      range: {
        start_date: '2026-04-26',
        end_date: '2026-04-26',
        timezone: 'UTC',
      },
      totals: {
        volume_ml: 850,
        effective_volume_ml: 850,
        target_ml: 2000,
        percent: 42.5,
      },
      days: [
        {
          date: '2026-04-26',
          target_ml: 2000,
          volume_ml: 850,
          effective_volume_ml: 850,
          percent: 42.5,
          event_count: 3,
        },
      ],
      events: [
        {
          id: 1,
          event_time: '2026-04-26T08:30:00Z',
          volume_ml: 250,
          effective_volume_ml: 250,
          drink_type_id: 1,
          drink_type_name: 'Water',
          hydration_factor: 1,
          source: 'manual',
          quick_action_label: 'Glass',
          undone_at: null,
        },
      ],
    };

    return apiOk(today);
  }

  if (path === '/api/quick-actions') {
    return apiOk({
      items: [
        { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 },
        { id: 2, label: 'Glass', volume_ml: 250, drink_type_id: 1, container_id: null, icon: 'glass-water', color: '#14a673', is_enabled: 1, sort_order: 20 },
        { id: 3, label: 'Bottle', volume_ml: 500, drink_type_id: 1, container_id: null, icon: 'bottle', color: '#d99027', is_enabled: 1, sort_order: 30 },
        { id: 4, label: 'Custom', volume_ml: null, drink_type_id: 1, container_id: null, icon: 'plus', color: '#334155', is_enabled: 1, sort_order: 40 },
      ],
    });
  }

  if (path === '/api/drink-types') {
    return apiOk({
      items: [
        { id: 1, name: 'Water', hydration_factor: 1, color: '#1479f2', is_default: 1 },
      ],
    });
  }

  if (path === '/api/containers') {
    return apiOk({
      items: [
        { id: 1, name: 'Glass', capacity_ml: 250, is_enabled: 1, sort_order: 10 },
      ],
    });
  }

  if (path === '/api/nfc-tags' && method === 'GET') {
    return apiOk({
      items: [
        { id: 1, label: 'Desk glass', mode: 'confirmation_page', action_type: 'log_intake', is_enabled: 1 },
      ],
    });
  }

  if (path === '/api/nfc-tags' && method === 'POST') {
    return apiOk({
      item: {
        id: 2,
        label: 'Desk glass',
        mode: 'confirmation_page',
        action_type: 'log_intake',
        is_enabled: 1,
        short_url: 'http://127.0.0.1:4173/s/demo-token',
      },
    }, 201);
  }

  if (path === '/api/push/config') {
    return apiOk({
      enabled: true,
      public_key: 'BOr7i27L4exampleFakePublicKeyForSmoke1234567890abcd',
      default_icon_url: 'http://127.0.0.1:4173/icon.svg',
      default_badge_url: 'http://127.0.0.1:4173/icon.svg',
      default_click_url: 'http://127.0.0.1:4173/app/',
    });
  }

  if (path === '/api/push-subscriptions') {
    return apiOk({
      items: [],
    });
  }

  if (path === '/api/intake' && method === 'POST') {
    return apiOk({
      event: {
        id: 99,
        event_time: '2026-04-26T09:00:00Z',
        volume_ml: 250,
        effective_volume_ml: 250,
        drink_type_id: 1,
        hydration_factor: 1,
        source: 'manual',
      },
    }, 201);
  }

  if (path.includes('/undo') && method === 'POST') {
    return apiOk({
      event: {
        id: 100,
        event_time: '2026-04-26T09:10:00Z',
        volume_ml: -250,
        effective_volume_ml: -250,
        drink_type_id: 1,
        hydration_factor: 1,
        source: 'undo',
      },
    });
  }

  return apiOk({});
}

async function fulfillJson(route: Route, mock: MockEnvelope): Promise<void> {
  await route.fulfill({
    status: mock.status ?? 200,
    contentType: 'application/json',
    body: JSON.stringify(mock.body),
  });
}

async function mockApi(page: Page, override?: ApiOverride): Promise<void> {
  await page.route('**/api/**', async (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname;
    const method = route.request().method();
    const mocked = override?.(method, path) ?? defaultApiResponse(method, path);

    await fulfillJson(route, mocked);
  });
}

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    const installMeta = () => {
      const ensureMeta = (name: string, content: string) => {
        let meta = document.querySelector(`meta[name="${name}"]`) as HTMLMetaElement | null;
        if (meta === null) {
          meta = document.createElement('meta');
          meta.name = name;
          (document.head ?? document.documentElement).appendChild(meta);
        }

        meta.content = content;
      };

      ensureMeta('ismenos-csrf-header', 'X-CSRF-TOKEN');
      ensureMeta('ismenos-csrf-token', 'csrf-initial');
    };

    installMeta();
  });

  await mockApi(page);
});

test('app loads and today page visible', async ({ page }) => {
  await page.goto('/');

  await expect(page.getByRole('heading', { name: 'Today' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Glass' })).toBeVisible();
});

test('history page visible', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('button', { name: 'History' }).click();

  await expect(page.getByRole('heading', { name: 'Daily' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'CSV' })).toBeVisible();
});

test('nfc page visible from settings', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();

  await expect(page.getByRole('heading', { name: 'Notifications' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Subscribe' })).toBeVisible();
  await expect(page.getByText('Support')).toBeVisible();
  await expect(page.getByText('Permission')).toBeVisible();
  await expect(page.getByText('Subscription')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'NFC' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Create NFC tag' })).toBeVisible();
});

test('service worker file is public and served', async ({ page }) => {
  const response = await page.request.get('/service-worker.js');

  expect(response.ok()).toBeTruthy();
  expect(response.headers()['content-type']).toContain('javascript');
  await expect.poll(async () => response.text()).toContain("const CACHE = 'ismenos-v1';");
});

test('unauthenticated api response redirects to login', async ({ page }) => {
  await page.route('**/login', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body><h1>Login</h1></body></html>',
    });
  });

  await mockApi(page, (method, path) => {
    if (method === 'GET' && path === '/api/me') {
      return apiError(401, 'unauthenticated', 'Authentication required.');
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');

  await expect(page).toHaveURL(/\/login$/);
  await expect(page.getByRole('heading', { name: 'Login' })).toBeVisible();
});

test('failed profile save shows session expired feedback', async ({ page }) => {
  await mockApi(page, (method, path) => {
    if (method === 'PATCH' && path === '/api/me') {
      return apiError(403, 'csrf_failed', 'CSRF token invalid or missing.');
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await page.getByRole('button', { name: 'Save' }).click();

  await expect(page.getByText('Session expired. Please refresh or login again.')).toBeVisible();
});

test('profile validation error stays inline', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await page.getByLabel('Daily target').fill('100');
  await page.getByRole('button', { name: 'Save' }).click();

  await expect(page.getByText('Daily target must be between 250 and 10000 ml.')).toBeVisible();
});

test('successful profile save shows success feedback', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await page.getByLabel('Name').fill('Saved User');
  await page.getByRole('button', { name: 'Save' }).click();

  await expect(page.getByText('Profile saved.')).toBeVisible();
});

test('frontend helper sends csrf header and uses rotated token on next write', async ({ page }) => {
  let writeCount = 0;

  await page.route('**/api/intake', async (route) => {
    writeCount += 1;

    expect(route.request().headers()['x-csrf-token']).toBe(writeCount === 1 ? 'csrf-initial' : 'csrf-rotated-1');

    await route.fulfill({
      status: 201,
      contentType: 'application/json',
      headers: {
        'X-ISMENOS-CSRF-TOKEN': writeCount === 1 ? 'csrf-rotated-1' : 'csrf-rotated-2',
      },
      body: JSON.stringify({
        ok: true,
        data: {
          event: {
            id: 99 + writeCount,
            event_time: '2026-04-26T09:00:00Z',
            volume_ml: 250,
            effective_volume_ml: 250,
            drink_type_id: 1,
            hydration_factor: 1,
            source: 'manual',
          },
        },
      }),
    });
  });

  await page.route('**/api/intake/*/undo', async (route) => {
    expect(route.request().headers()['x-csrf-token']).toBe('csrf-rotated-1');

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      headers: {
        'X-ISMENOS-CSRF-TOKEN': 'csrf-rotated-2',
      },
      body: JSON.stringify({
        ok: true,
        data: {
          event: {
            id: 200,
            event_time: '2026-04-26T09:10:00Z',
            volume_ml: -250,
            effective_volume_ml: -250,
            drink_type_id: 1,
            hydration_factor: 1,
            source: 'undo',
          },
        },
      }),
    });
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Glass' }).click();
  await expect(page.getByText('Glass logged.')).toBeVisible();

  await page.getByRole('button', { name: 'Undo last event' }).click();
  await expect(page.getByText('Last event undone.')).toBeVisible();
});
