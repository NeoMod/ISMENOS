import { expect, test, type Locator, type Page, type Route } from '@playwright/test';

type MockEnvelope = {
  status?: number;
  body: unknown;
};

type ApiOverride = (method: string, path: string) => MockEnvelope | null;
type PushEnvironmentOptions = {
  currentEndpoint?: string | null;
  permission?: NotificationPermission;
  requestPermissionResult?: NotificationPermission;
  subscribeEndpoint?: string;
};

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

function emptyStatsPayload(date = '2026-04-26') {
  return {
    profile: {
      id: 1,
      display_name: 'Ismenos User',
      timezone: 'UTC',
      daily_target_ml: 2000,
      preferred_unit: 'ml',
      theme: 'system',
    },
    range: {
      start_date: date,
      end_date: date,
      timezone: 'UTC',
    },
    totals: {
      volume_ml: 0,
      effective_volume_ml: 0,
      target_ml: 2000,
      percent: 0,
    },
    days: [],
    events: [],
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
      account: { login_name: 'admin', is_admin: true },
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

  if (path === '/api/today' || path === '/api/history') {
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
        volume_ml: 1050,
        effective_volume_ml: 970,
        target_ml: 2000,
        percent: 48.5,
      },
      days: [
        {
          date: '2026-04-26',
          target_ml: 2000,
          volume_ml: 1050,
          effective_volume_ml: 970,
          percent: 48.5,
          event_count: 4,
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
          container_name: 'Glass',
          undone_at: null,
        },
        {
          id: 2,
          event_time: '2026-04-26T10:15:00Z',
          volume_ml: 200,
          effective_volume_ml: 160,
          drink_type_id: 2,
          drink_type_name: 'Coffee',
          hydration_factor: 0.8,
          source: 'manual',
          quick_action_label: null,
          container_name: 'Mug',
          undone_at: null,
        },
      ],
    };

    return apiOk(today);
  }

  if (path === '/api/stats/weekly') {
    return apiOk({
      profile: {
        id: 1,
        display_name: 'Ismenos User',
        timezone: 'UTC',
        daily_target_ml: 2000,
        preferred_unit: 'ml',
        theme: 'system',
      },
      range: {
        start_date: '2026-04-20',
        end_date: '2026-04-26',
        timezone: 'UTC',
      },
      totals: {
        volume_ml: 11850,
        effective_volume_ml: 11520,
        target_ml: 14000,
        percent: 82,
      },
      days: [
        { date: '2026-04-20', target_ml: 2000, volume_ml: 1600, effective_volume_ml: 1600, percent: 80, event_count: 4 },
        { date: '2026-04-21', target_ml: 2000, volume_ml: 2100, effective_volume_ml: 2100, percent: 105, event_count: 5 },
        { date: '2026-04-22', target_ml: 2000, volume_ml: 1750, effective_volume_ml: 1680, percent: 84, event_count: 4 },
        { date: '2026-04-23', target_ml: 2000, volume_ml: 2300, effective_volume_ml: 2300, percent: 115, event_count: 6 },
        { date: '2026-04-24', target_ml: 2000, volume_ml: 1400, effective_volume_ml: 1400, percent: 70, event_count: 3 },
        { date: '2026-04-25', target_ml: 2000, volume_ml: 1200, effective_volume_ml: 1200, percent: 60, event_count: 3 },
        { date: '2026-04-26', target_ml: 2000, volume_ml: 1500, effective_volume_ml: 1240, percent: 62, event_count: 4 },
      ],
      events: [],
    });
  }

  if (path === '/api/users') {
    return apiOk({ items: [{ id: 1, login_name: 'admin', display_name: 'Ismenos User', is_admin: true, is_enabled: true }] });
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
        { id: 2, name: 'Coffee', hydration_factor: 0.8, color: '#92400e', is_default: 0 },
        { id: 3, name: 'Tea', hydration_factor: 0.9, color: '#16a34a', is_default: 0 },
        { id: 4, name: 'Sports drink', hydration_factor: 1, color: '#ea580c', is_default: 0 },
        { id: 5, name: 'Electrolyte', hydration_factor: 1.1, color: '#059669', is_default: 0 },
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

  if (path === '/api/notification-targets') {
    return apiOk({
      items: [],
    });
  }

  if (path === '/api/notification-rules') {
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

async function mockPushEnvironment(page: Page, options: PushEnvironmentOptions = {}): Promise<void> {
  await page.addInitScript((config: PushEnvironmentOptions) => {
    const state = {
      endpoint: config.currentEndpoint ?? null,
      permission: config.permission ?? 'default',
      requestPermissionResult: config.requestPermissionResult ?? config.permission ?? 'default',
      subscribeEndpoint: config.subscribeEndpoint ?? 'https://push.example.test/device-current',
    };

    const buildSubscription = (endpoint: string) => ({
      endpoint,
      options: {
        userVisibleOnly: true,
        applicationServerKey: null,
      },
      toJSON() {
        return {
          endpoint,
          expirationTime: null,
          keys: {
            p256dh: 'fake-p256dh',
            auth: 'fake-auth',
          },
        };
      },
      unsubscribe() {
        state.endpoint = null;
        return Promise.resolve(true);
      },
    });

    const registration = {
      pushManager: {
        async getSubscription() {
          return state.endpoint ? buildSubscription(state.endpoint) : null;
        },
        async subscribe() {
          state.endpoint = state.subscribeEndpoint;
          return buildSubscription(state.endpoint);
        },
      },
    };

    class MockNotification {
      static requestPermission() {
        state.permission = state.requestPermissionResult;
        return Promise.resolve(state.requestPermissionResult);
      }
    }

    Object.defineProperty(MockNotification, 'permission', {
      configurable: true,
      get: () => state.permission,
    });

    Object.defineProperty(window, 'Notification', {
      configurable: true,
      value: MockNotification,
    });

    Object.defineProperty(window, 'PushManager', {
      configurable: true,
      value: function PushManager() {},
    });

    Object.defineProperty(navigator, 'serviceWorker', {
      configurable: true,
      value: {
        ready: Promise.resolve(registration),
        getRegistration: async () => registration,
        register: async () => registration,
      },
    });
  }, options);
}

/** Settings page name → its menu group and, when the group has several pages, its tab. */
const SETTINGS_PAGES: Record<string, [group: string, tab?: string]> = {
  Profile: ['Profile'],
  'Quick actions': ['Drinks', 'Actions'],
  Containers: ['Drinks', 'Containers'],
  'Drink types': ['Drinks', 'Types'],
  'NFC tags': ['NFC'],
  Schedule: ['Notifications', 'Schedule'],
  'Push devices': ['Notifications', 'Devices'],
  'Apprise targets': ['Notifications', 'Apprise'],
  People: ['People'],
};

async function openSettingsSection(page: Page, name: string): Promise<Locator> {
  const [group, tab] = SETTINGS_PAGES[name];
  await page.getByRole('navigation', { name: 'Settings' }).getByRole('button', { name: group }).click();
  // The menu lies over the page while the mouse is on it.
  await page.mouse.move(1, 1);
  if (tab) {
    await page.getByRole('group', { name: group }).getByRole('button', { name: tab }).click();
  }

  return page.getByRole('region', { name, exact: true });
}

/** Longer than the hold needed to confirm a delete. */
const HOLD = { delay: 1200 };

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    const installMeta = () => {
      // Init scripts run before <html> exists; appending then throws and the tokens are never set.
      if (document.documentElement === null) {
        document.addEventListener('DOMContentLoaded', installMeta, { once: true });
        return;
      }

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

  await page.addInitScript(() => {
    const messages: string[] = [];

    Object.defineProperty(window, '__ismenosConfirmMessages', {
      configurable: true,
      value: messages,
    });

    window.confirm = (message?: string) => {
      messages.push(String(message ?? ''));
      return true;
    };
  });

  await mockPushEnvironment(page);
  await mockApi(page);
});

test('app loads and today page visible', async ({ page }) => {
  await page.goto('/');

  await expect(page.getByRole('heading', { name: 'Today' })).toBeVisible();
  await expect(page.getByRole('button', { name: /^Glass/ })).toBeVisible();
  await expect(page.getByText('Daily progress')).toHaveCount(0);
  await expect(page.getByText(/% of 2,000 ml|% of 2000 ml/)).toBeVisible();
});

test('loading state shows no demo values and empty api resolves to zero state', async ({ page }) => {
  let releaseApi = () => {};
  const apiReleased = new Promise<void>((resolve) => { releaseApi = resolve; });
  await page.route('**/api/**', async (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname;
    const method = route.request().method();

    await apiReleased;

    if (path === '/api/me' && method === 'GET') {
      await fulfillJson(route, apiOk({
        profile: {
          id: 1,
          display_name: 'Empty User',
          timezone: 'UTC',
          daily_target_ml: 2000,
          preferred_unit: 'ml',
          theme: 'system',
        },
      }));
      return;
    }

    if ((path === '/api/today' || path === '/api/history' || path === '/api/stats/weekly') && method === 'GET') {
      await fulfillJson(route, apiOk(emptyStatsPayload()));
      return;
    }

    if (path === '/api/quick-actions' && method === 'GET') {
      await fulfillJson(route, apiOk({ items: [] }));
      return;
    }

    if (path === '/api/drink-types' && method === 'GET') {
      await fulfillJson(route, apiOk({ items: [] }));
      return;
    }

    if (path === '/api/containers' && method === 'GET') {
      await fulfillJson(route, apiOk({ items: [] }));
      return;
    }

    if (path === '/api/nfc-tags' && method === 'GET') {
      await fulfillJson(route, apiOk({ items: [] }));
      return;
    }

    await fulfillJson(route, defaultApiResponse(method, path));
  });

  await page.goto('/');
  await expect(page.getByText('Loading dashboard…')).toBeVisible();
  await expect(page.getByText('900 ml')).toHaveCount(0);
  await expect(page.getByText('2,400 ml')).toHaveCount(0);
  releaseApi();

  await expect(page.getByText(/0% of 2,000 ml|0% of 2000 ml/)).toBeVisible();
  await expect(page.getByText('Nothing logged yet today')).toBeVisible();

  await page.getByRole('button', { name: 'Stats' }).click();
  await expect(page.getByRole('heading', { name: 'Last 7 days' })).toBeVisible();
  await expect(page.getByText(/1,600 ml of 2,000 ml|1600 ml of 2000 ml/)).toHaveCount(0);
  await expect(page.getByText('0 ml', { exact: true }).filter({ visible: true }).first()).toBeVisible();
});

test('history page visible', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('navigation').getByRole('button', { name: 'History' }).click();

  await expect(page.getByRole('heading', { name: 'Daily' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Events' })).toBeVisible();
  await expect(page.getByText('Coffee · 0.80x hydration · Mug').filter({ visible: true })).toBeVisible();
  await expect(page.getByRole('link', { name: 'CSV' })).toBeVisible();
});

test('dark mode keeps text readable on every screen', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.goto('/');

  for (const name of ['today', 'history', 'stats', 'settings', 'settings/drinks/actions', 'settings/drinks/containers', 'settings/drinks/types', 'settings/nfc', 'settings/notifications/schedule', 'settings/notifications/devices', 'settings/notifications/apprise', 'settings/people']) {
    await page.goto(`/#/${name}`);
    await expect(page.locator('main .animate-pulse')).toHaveCount(0);
    // Let the selected tab's highlight finish gliding.
    await page.waitForTimeout(350);
    // Text whose colour is close to its background, measured as WCAG contrast.
    const unreadable = await page.evaluate(() => {
      const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!;
      const rgba = (color: string) => {
        context.clearRect(0, 0, 1, 1);
        context.fillStyle = color;
        context.fillRect(0, 0, 1, 1);
        return [...context.getImageData(0, 0, 1, 1).data];
      };
      const luminance = ([r, g, b]: number[]) => [r, g, b]
        .map((value) => value / 255)
        .map((value) => (value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4))
        .reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);

      return [...document.querySelectorAll<HTMLElement>('h1, h2, h3, p, span, label, button, a, input, select')]
        .filter((element) => element.offsetParent !== null && !element.closest('.water-card, :disabled'))
        .filter((element) => element.matches('input, select') || [...element.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent?.trim()))
        .flatMap((element) => {
          let background = [2, 6, 23, 255];
          for (let parent: HTMLElement | null = element; parent; parent = parent.parentElement) {
            const color = rgba(getComputedStyle(parent).backgroundColor);
            if (color[3] > 200) {
              background = color;
              break;
            }
          }
          const [light, dark] = [luminance(rgba(getComputedStyle(element).color)), luminance(background)].sort((a, b) => b - a);
          const contrast = (light + 0.05) / (dark + 0.05);
          return contrast < 3 ? [`${element.tagName} "${element.textContent?.trim().slice(0, 30)}" ${contrast.toFixed(1)}`] : [];
        });
    });
    expect(unreadable, name).toEqual([]);
  }
});

test('day/night button saves the choice at once and goes back when saving fails', async ({ page }) => {
  let theme = 'light';
  let fail = false;
  const sent: unknown[] = [];
  await page.route('**/api/me', async (route) => {
    if (route.request().method() === 'PATCH') {
      if (fail) return fulfillJson(route, apiError(500, 'server_error', 'Broken.'));
      sent.push(route.request().postDataJSON());
      theme = route.request().postDataJSON().theme;
    }
    const me = defaultApiResponse('GET', '/api/me').body as { data: { profile: object } };
    return fulfillJson(route, apiOk({ ...me.data, profile: { ...me.data.profile, theme } }));
  });
  await page.goto('/#/settings/profile');
  await page.getByLabel('Name', { exact: true }).fill('Unsaved name');
  await page.getByRole('button', { name: 'Switch to dark mode' }).click();
  await expect(page.locator('html')).toHaveClass(/dark/);
  await expect(page.getByRole('button', { name: 'Switch to light mode' })).toBeEnabled();
  await expect(page.getByLabel('Name', { exact: true })).toHaveValue('Unsaved name');
  expect(sent).toEqual([{ theme: 'dark' }]);

  await page.reload();
  await expect(page.locator('html')).toHaveClass(/dark/);
  fail = true;
  await page.getByRole('button', { name: 'Switch to light mode' }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await expect(page.locator('html')).toHaveClass(/dark/);
});

test('mobile stats keeps bottom nav visible', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');
  await page.getByRole('button', { name: 'Stats' }).click();

  const settingsButton = page.getByRole('button', { name: 'Settings' });
  const box = await settingsButton.boundingBox();

  expect(box).not.toBeNull();
  expect((box?.y ?? 1000) + (box?.height ?? 0)).toBeLessThanOrEqual(844);
  await expect(page.getByRole('heading', { name: 'Last 7 days' })).toBeVisible();
  await expect(page.getByRole('img', { name: /Water per day over 7 days. Daily target reached on 2/ })).toBeVisible({ timeout: 15_000 });
  await expect(page.getByRole('row', { name: /1,600 ml.*80%/ })).toBeVisible();
  await expect(page.getByText('2 of 7')).toBeVisible();
});

test('stats chart draws, explains a day on hover, and follows the chosen range', async ({ page }) => {
  const requested: string[] = [];
  page.on('request', (request) => requested.push(request.url()));
  await page.goto('/#/stats');
  const chart = page.getByRole('img', { name: /Water per day over 7 days/ });
  // The chart library loads on demand, which is slow the first time the dev server prepares it.
  await expect(chart.locator('canvas')).toBeVisible({ timeout: 15_000 });
  const box = (await chart.boundingBox())!;
  await page.mouse.move(box.x + box.width * 0.6, box.y + box.height * 0.5);
  await expect(chart.getByText(/ml of 2,000 ml/)).toBeVisible();

  await page.getByRole('button', { name: /^Stats range/ }).click();
  await page.getByRole('dialog', { name: 'Stats range' }).getByText('30 days').click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(page.getByRole('heading', { name: 'Last 30 days' })).toBeVisible();
  const query = new URL(requested.filter((url) => url.includes('/api/history?')).at(-1)!).searchParams;
  expect((Date.parse(query.get('end')!) - Date.parse(query.get('start')!)) / 86_400_000).toBe(29);
});

test('admin adds, resets and turns off a person; others have no People page', async ({ page }) => {
  let people = [{ id: 1, login_name: 'admin', display_name: 'Alex', is_admin: true, is_enabled: true }];
  const patches: unknown[] = [];
  let isAdmin = true;
  await mockApi(page, (method, path) => {
    if (path === '/api/users' && method === 'GET') return apiOk({ items: people });
    if (path !== '/api/me' || method !== 'GET') return null;
    const me = defaultApiResponse(method, path).body as { data: object };
    return apiOk({ ...me.data, account: { login_name: 'x', is_admin: isAdmin } });
  });
  await page.route('**/api/users', async (route) => {
    if (route.request().method() !== 'POST') return route.fallback();
    const payload = route.request().postDataJSON();
    if (payload.login_name === 'admin') return fulfillJson(route, apiError(422, 'validation_error', 'login_name is already taken.'));
    people = [...people, { id: 2, login_name: payload.login_name, display_name: payload.display_name, is_admin: false, is_enabled: true }];
    return fulfillJson(route, apiOk({ item: people[1] }, 201));
  });
  await page.route('**/api/users/2', async (route) => {
    const payload = route.request().postDataJSON();
    patches.push(payload);
    people = people.map((person) => (person.id === 2 ? { ...person, ...('is_enabled' in payload ? payload : {}) } : person));
    return fulfillJson(route, apiOk({ item: people[1] }));
  });

  await page.goto('/#/settings');
  const section = await openSettingsSection(page, 'People');
  await expect(section.getByRole('switch')).toHaveCount(0);
  await section.getByLabel('Name', { exact: true }).fill('Sam');
  await section.getByLabel('Login name').fill('admin');
  await section.getByLabel(/First password/).fill('first-password-1');
  await section.getByRole('button', { name: 'Add person' }).click();
  await expect(section.getByText('That login name is already taken.')).toBeVisible();
  await section.getByLabel('Login name').fill('sam');
  await section.getByRole('button', { name: 'Add person' }).click();
  await expect(page.getByText('Sam can now sign in.')).toBeVisible();

  await section.getByRole('button', { name: 'Reset password for Sam' }).click();
  await section.getByLabel('New password for Sam').fill('second-password-2');
  await section.getByRole('button', { name: 'Set password', exact: true }).click();
  await expect(page.getByText(/New password set/)).toBeVisible();
  await section.getByRole('switch', { name: 'Sam enabled' }).click();
  await expect(section.getByRole('switch', { name: 'Sam enabled' })).toHaveAttribute('aria-checked', 'false');
  expect(patches).toEqual([{ password: 'second-password-2' }, { is_enabled: false }]);

  isAdmin = false;
  await page.reload();
  await expect(page.getByRole('region', { name: 'Profile' })).toBeVisible();
  await expect(page.getByRole('button', { name: /People/ })).toHaveCount(0);
});

test('reminders can be added, tested, paused and explain why they cannot be delivered', async ({ page }) => {
  let rule: Record<string, unknown> | null = null;
  const calls: [string, string, unknown][] = [];
  await page.route('**/api/notification-rules**', async (route) => {
    const request = route.request();
    if (request.method() === 'GET') return fulfillJson(route, apiOk({ items: rule ? [rule] : [] }));
    const payload = request.postDataJSON() ?? {};
    calls.push([request.method(), new URL(request.url()).pathname, payload]);
    if (request.url().endsWith('/test')) return fulfillJson(route, apiOk({ sent: 0, problem: 'no_devices' }));
    rule = { id: 5, last_sent_at: null, last_failed_at: null, problem: 'no_devices', ...rule, ...payload };
    return fulfillJson(route, apiOk({ item: rule }));
  });

  await page.goto('/#/settings');
  const section = await openSettingsSection(page, 'Schedule');
  const pickTime = async (label: string, hour: string, minute: string) => {
    await section.getByRole('button', { name: new RegExp(`^${label} \\d`) }).click();
    await section.getByRole('button', { name: `${label} hour ${hour}` }).click();
    await section.getByRole('button', { name: `${label} minute ${minute}` }).click();
  };
  await pickTime('Until', '08', '00');
  await section.getByRole('button', { name: 'Add notification' }).click();
  await expect(section.getByText('Choose two different times.')).toBeVisible();
  expect(calls).toEqual([]);

  await section.getByRole('button', { name: /^Until hours/ }).click();
  await section.getByRole('button', { name: 'Until hour 02' }).click();
  await expect(section.getByText(/This runs past midnight/)).toBeVisible();
  await section.getByRole('button', { name: /^Until hours/ }).click();
  await section.getByRole('button', { name: 'Until hour 20' }).click();
  await section.getByRole('button', { name: 'Until minute 30' }).click();
  await section.getByRole('button', { name: /^At most every/ }).click();
  await section.getByRole('button', { name: '1.5 hours', exact: true }).click();
  await section.getByRole('button', { name: /^Timezone/ }).click();
  await section.getByLabel('Search timezones').fill('new york');
  await section.getByRole('button', { name: 'America/New York' }).click();
  await section.getByRole('button', { name: 'Add notification' }).click();
  await expect(section.getByText('At most every 1.5 hours, 08:00 to 20:30 (America/New_York)')).toBeVisible();
  expect(calls[0]).toEqual(['POST', '/api/notification-rules', { type: 'behind_goal', target_id: null, send_time: '08:00', timezone: 'America/New_York', end_time: '20:30', interval_minutes: 90, enabled: true }]);

  await expect(section.getByText(/No device is subscribed yet/)).toBeVisible();
  await section.getByRole('button', { name: 'Send test' }).click();
  await expect(page.getByRole('alert').or(page.getByRole('status')).getByText(/No device is subscribed yet/)).toBeVisible();

  await section.getByRole('switch').click();
  await expect(section.getByRole('switch')).toHaveAttribute('aria-checked', 'false');
  expect(calls.at(-1)).toEqual(['PATCH', '/api/notification-rules/5', { enabled: false }]);

  await section.getByRole('switch').click();
  await section.getByRole('button', { name: 'Set up this device' }).click();
  await expect(page.getByRole('region', { name: 'Push devices' }).or(page.getByRole('region', { name: /device/i })).first()).toBeVisible();
});

test('quiet hours can be set past midnight and turned off', async ({ page }) => {
  const sent: Record<string, unknown>[] = [];
  await page.route('**/api/me', async (route) => {
    if (route.request().method() !== 'PATCH') return route.fallback();
    sent.push(route.request().postDataJSON());
    return fulfillJson(route, apiOk({ profile: sent.at(-1) }));
  });
  await page.goto('/#/settings/notifications/schedule');
  const quiet = page.getByRole('checkbox', { name: 'Quiet hours' });
  const dialog = page.getByRole('dialog', { name: 'Quiet hours' });
  await quiet.click();
  await dialog.getByRole('button', { name: 'Cancel' }).click();
  await expect(quiet).not.toBeChecked();
  await quiet.click();
  await dialog.getByRole('button', { name: /^Quiet from \d/ }).click();
  await dialog.getByRole('button', { name: 'Quiet from hour 23' }).click();
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByRole('status').getByText('Quiet from 23:00 to 07:00.')).toBeVisible();
  await expect(quiet).toBeChecked();
  await quiet.click();
  await expect(quiet).not.toBeChecked();
  expect(sent).toEqual([{ quiet_start: '23:00', quiet_end: '07:00' }, { quiet_start: null, quiet_end: null }]);
});

test('desktop settings menu opens over the page without moving it', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/#/settings/nfc');
  const menu = page.getByRole('navigation', { name: 'Settings' });
  const card = page.getByRole('region', { name: 'NFC tags' });
  const before = await card.boundingBox();
  expect((await menu.boundingBox())!.width).toBeLessThan(80);
  await menu.hover();
  await expect.poll(async () => (await menu.boundingBox())!.width).toBeGreaterThan(280);
  expect(await card.boundingBox()).toEqual(before);
  await page.mouse.move(1, 1);
  await expect.poll(async () => (await menu.boundingBox())!.width).toBeLessThan(80);
});

test('phone rows delete with a long swipe only, and Custom stays', async ({ browser }) => {
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
  const page = await context.newPage();
  await mockPushEnvironment(page);
  let actions = [
    { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 },
    { id: 4, label: 'Custom', volume_ml: null, drink_type_id: 1, container_id: null, icon: 'plus', color: '#334155', is_enabled: 1, sort_order: 40 },
  ];
  const deleted: string[] = [];
  await mockApi(page, (method, path) => {
    if (path === '/api/quick-actions' && method === 'GET') return apiOk({ items: actions });
    if (method === 'DELETE') {
      deleted.push(path);
      actions = actions.filter((action) => !path.endsWith(`/${action.id}`));
      return apiOk({ deleted: true });
    }
    return defaultApiResponse(method, path);
  });
  await page.goto('/#/settings/drinks/actions');
  const card = page.getByRole('region', { name: 'Quick actions' });
  const swipe = async (label: string, distance: number) => {
    const row = card.getByText(label, { exact: true });
    await row.scrollIntoViewIfNeeded();
    await page.evaluate(() => window.scrollBy(0, 150));
    const box = (await row.boundingBox())!;
    const y = box.y + box.height / 2;
    const touch = await context.newCDPSession(page);
    const send = (type: 'touchStart' | 'touchMove' | 'touchEnd', x: number) => touch.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y }] });
    await send('touchStart', 330);
    for (let step = 1; step <= 8; step += 1) await send('touchMove', 330 - (distance * step) / 8);
    await send('touchEnd', 0);
  };

  await swipe('Sip', 90);
  await swipe('Custom', 280);
  await page.waitForTimeout(400);
  expect(deleted).toEqual([]);
  await swipe('Sip', 280);
  await expect(page.getByText('Quick action deleted.')).toBeVisible();
  await expect(card.getByText('Sip', { exact: true })).toHaveCount(0);
  await expect(card.getByText('Custom', { exact: true })).toBeVisible();
  expect(deleted).toEqual(['/api/quick-actions/1']);
  await context.close();
});

test('own password change checks the repeat and reports a wrong current password', async ({ page }) => {
  const sent: unknown[] = [];
  await page.route('**/api/me/password', async (route) => {
    sent.push(route.request().postDataJSON());
    await fulfillJson(route, sent.length === 1 ? apiError(422, 'validation_error', 'current_password is incorrect.') : apiOk({ changed: true }));
  });
  await page.goto('/#/settings/profile');
  const section = page.getByRole('region', { name: 'Password' });
  await section.getByLabel('Current password').fill('old-password-1');
  await section.getByLabel('New password', { exact: true }).fill('new-password-22');
  await section.getByLabel('Repeat new password').fill('new-password-23');
  await section.getByRole('button', { name: 'Change password' }).click();
  await expect(section.getByText('The new passwords do not match.')).toBeVisible();
  expect(sent).toEqual([]);

  await section.getByLabel('Repeat new password').fill('new-password-22');
  await section.getByRole('button', { name: 'Change password' }).click();
  await expect(section.getByText('The current password is wrong.')).toBeVisible();
  await section.getByRole('button', { name: 'Change password' }).click();
  await expect(page.getByText(/Password changed/)).toBeVisible();
  expect(sent[1]).toEqual({ current_password: 'old-password-1', new_password: 'new-password-22' });
});

test('settings opens every page from its menu', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await expect(page.getByRole('region', { name: 'Profile' })).toBeVisible();

  for (const name of Object.keys(SETTINGS_PAGES)) {
    const section = await openSettingsSection(page, name);
    await expect(section.getByRole('heading', { name, exact: true })).toBeVisible();
  }

  const pushDevices = await openSettingsSection(page, 'Push devices');
  await expect(pushDevices.getByRole('button', { name: 'Subscribe this device', exact: true })).toBeVisible();
  await expect(pushDevices.getByText('Permission', { exact: true })).toBeVisible();
  await expect(pushDevices.getByText('This device', { exact: true })).toBeVisible();

  await page.reload();
  await expect(pushDevices).toBeVisible();
});

test('phone settings start with the menu and the back button returns to it', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const menu = page.getByRole('navigation', { name: 'Settings' });
  await expect(menu).toBeVisible();
  await expect(page.getByRole('region', { name: 'Profile' })).toBeHidden();

  const nfc = await openSettingsSection(page, 'NFC tags');
  await expect(nfc).toBeVisible();
  await expect(menu).toBeHidden();
  await page.goBack();
  await expect(menu).toBeVisible();
  await page.goBack();
  await expect(page.getByRole('heading', { name: 'Quick log' })).toBeVisible();
});

test('only the page itself scrolls, never sideways', async ({ page }) => {
  for (const width of [1440, 1024, 390, 320]) {
    await page.setViewportSize({ width, height: 844 });
    for (const hash of ['today', 'history', 'stats', 'settings', 'settings/drinks/actions', 'settings/drinks/types', 'settings/nfc', 'settings/notifications/schedule', 'settings/people']) {
      await page.goto(`/#/${hash}`);
      await expect(page.locator('main .animate-pulse')).toHaveCount(0);
      const problems = await page.evaluate(() => [
        ...(document.documentElement.scrollWidth > window.innerWidth ? ['page scrolls sideways'] : []),
        ...[...document.querySelectorAll('body *')]
          .filter((element) => /auto|scroll/.test(getComputedStyle(element).overflowY) && element.tagName !== 'TEXTAREA' && element.scrollHeight > element.clientHeight)
          .map((element) => element.className),
      ]);
      expect(problems, `${hash} at ${width}px`).toEqual([]);
    }
  }
});

test('service worker file is public and served', async ({ page }) => {
  const response = await page.request.get('/service-worker.js');

  expect(response.ok()).toBeTruthy();
  expect(response.headers()['content-type']).toContain('javascript');
  await expect.poll(async () => response.text()).toContain("const CACHE = 'ismenos-v2';");
});

test('service worker serves fresh shell online, cached shell offline, and skips error responses', async ({ page }) => {
  const source = await (await page.request.get('/service-worker.js')).text();
  const result = await page.evaluate(async (code) => {
    const store = new Map<string, Response>();
    const cache = { put: async (request: Request, response: Response) => { store.set(request.url, response); } };
    const fakeCaches = {
      open: async () => cache,
      match: async (request: Request) => store.get(request.url)?.clone(),
    };
    const handlers: Record<string, (event: unknown) => void> = {};
    const fakeSelf = {
      location: { origin: 'https://water.test' },
      addEventListener: (type: string, handler: (event: unknown) => void) => { handlers[type] = handler; },
    };
    let network: () => Promise<Response> = async () => new Response('');
    new Function('self', 'caches', 'fetch', 'clients', code)(fakeSelf, fakeCaches, () => network(), {});

    const load = async (path: string, status: number, body: string) => {
      network = async () => {
        if (status === 0) throw new TypeError('offline');
        return new Response(body, { status });
      };
      const pending: Promise<unknown>[] = [];
      let response: Promise<Response> | undefined;
      handlers.fetch({
        request: new Request(`https://water.test${path}`),
        respondWith: (value: Promise<Response>) => { response = value; },
        waitUntil: (value: Promise<unknown>) => { pending.push(value); },
      });
      const text = await (await response!).text();
      await Promise.all(pending);
      return text;
    };

    return [
      await load('/app/', 200, 'old'),
      await load('/app/', 200, 'new'),
      await load('/app/', 500, 'broken'),
      await load('/app/', 0, ''),
      await load('/app/assets/a.js', 404, 'missing'),
      await load('/app/assets/a.js', 200, 'asset'),
      await load('/app/assets/a.js', 0, ''),
    ];
  }, source);

  expect(result).toEqual(['old', 'new', 'broken', 'new', 'missing', 'asset', 'asset']);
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
  // Above the app's 10000 ml limit but valid for the input's native min/step, so the app's own check runs.
  await page.getByLabel('Daily target').fill('20000');
  await page.getByRole('button', { name: 'Save' }).click();

  await expect(page.getByText('Daily target must be between 250 and 10000 ml.')).toBeVisible();
});

test('successful profile save shows success feedback', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await page.getByRole('region', { name: 'Profile' }).getByLabel('Name').fill('Saved User');
  await page.getByRole('button', { name: 'Save' }).click();

  await expect(page.getByText('Profile saved.')).toBeVisible();
});

test('custom intake sends selected drink type', async ({ page }) => {
  let postedDrinkTypeId: number | null = null;
  let postedVolumeMl: number | null = null;

  await page.route('**/api/intake', async (route) => {
    const payload = JSON.parse(route.request().postData() ?? '{}');
    postedDrinkTypeId = payload.drink_type_id ?? null;
    postedVolumeMl = payload.volume_ml ?? null;

    await fulfillJson(route, apiOk({
      event: {
        id: 99,
        event_time: '2026-04-26T11:00:00Z',
        volume_ml: payload.volume_ml ?? 245,
        effective_volume_ml: Math.round((payload.volume_ml ?? 245) * (payload.drink_type_id === 3 ? 0.9 : 0.8)),
        drink_type_id: payload.drink_type_id,
        hydration_factor: payload.drink_type_id === 3 ? 0.9 : 0.8,
        source: 'manual',
      },
    }, 201));
  });

  await page.goto('/');
  await page.getByRole('button', { name: /Custom/i }).click();
  await page.getByLabel('Custom volume').fill('245');
  await expect(page.getByText('1.00x hydration · 245 ml effective')).toBeVisible();
  await page.getByLabel('Drink type').filter({ visible: true }).selectOption('3');
  await expect(page.getByText('0.90x hydration · 221 ml effective')).toBeVisible();
  await page.getByRole('button', { name: 'Log' }).click();

  await expect.poll(() => postedDrinkTypeId).toBe(3);
  await expect.poll(() => postedVolumeMl).toBe(245);
  await expect(page.getByText('245 ml logged.')).toBeVisible();
});

test('quick action created in settings can be used on today screen', async ({ page }) => {
  let quickActions = [
    { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 },
    { id: 2, label: 'Glass', volume_ml: 250, drink_type_id: 1, container_id: 1, icon: 'glass-water', color: '#14a673', is_enabled: 1, sort_order: 20 },
    { id: 3, label: 'Bottle', volume_ml: 500, drink_type_id: 1, container_id: null, icon: 'bottle', color: '#d99027', is_enabled: 1, sort_order: 30 },
    { id: 4, label: 'Custom', volume_ml: null, drink_type_id: 1, container_id: null, icon: 'plus', color: '#334155', is_enabled: 1, sort_order: 40 },
  ];
  let usedQuickActionId: number | null = null;

  await mockApi(page, (method, path) => {
    if (path === '/api/quick-actions' && method === 'GET') {
      return apiOk({ items: quickActions });
    }

    if (path === '/api/quick-actions' && method === 'POST') {
      quickActions = [
        ...quickActions,
        { id: 5, label: 'Espresso', volume_ml: 245, drink_type_id: 2, container_id: null, icon: 'sip', color: '#92400e', is_enabled: 1, sort_order: 50 },
      ];

      return apiOk({ item: quickActions[quickActions.length - 1] }, 201);
    }

    return defaultApiResponse(method, path);
  });

  await page.route('**/api/intake', async (route) => {
    const payload = JSON.parse(route.request().postData() ?? '{}');
    usedQuickActionId = payload.quick_action_id ?? null;

    await fulfillJson(route, apiOk({
      event: {
        id: 105,
        event_time: '2026-04-26T12:00:00Z',
        volume_ml: 245,
        effective_volume_ml: 196,
        drink_type_id: 2,
        hydration_factor: 0.8,
        source: 'quick_action',
      },
    }, 201));
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const quickActionsCard = await openSettingsSection(page, 'Quick actions');
  await quickActionsCard.getByRole('button', { name: 'New action' }).click();
  await quickActionsCard.getByRole('heading', { name: 'Quick Actions' }).scrollIntoViewIfNeeded();
  await expect(quickActionsCard.getByLabel('Name')).toBeFocused();
  await expect(quickActionsCard.getByText('Create new action')).toBeVisible();
  await expect(quickActionsCard.getByText('Existing actions')).toBeVisible();
  await expect(quickActionsCard.getByRole('button', { name: 'Direct' })).toBeVisible();
  await expect(quickActionsCard.getByRole('button', { name: 'Container' })).toBeVisible();
  await expect(quickActionsCard.getByLabel('Volume')).toBeVisible();
  await expect(quickActionsCard.getByLabel('Container')).toHaveCount(0);
  await quickActionsCard.getByLabel('Name').fill('Espresso');
  await quickActionsCard.getByLabel('Volume').fill('245');
  await quickActionsCard.getByLabel('Drink type').selectOption('2');
  await expect(quickActionsCard.getByText('0.80x hydration · 196 ml effective')).toBeVisible();
  await expect(quickActionsCard.getByRole('button', { name: 'Create' })).toBeVisible();
  await quickActionsCard.getByRole('button', { name: 'Create' }).click();
  await expect(page.getByText('Quick action created.')).toBeVisible();
  await quickActionsCard.getByRole('button', { name: 'Edit' }).last().click();
  await expect(quickActionsCard.getByRole('button', { name: 'Save' })).toBeVisible();
  await expect(quickActionsCard.getByLabel('Volume')).toBeFocused();
  await quickActionsCard.getByLabel('Volume').click();
  await quickActionsCard.getByLabel('Volume').fill('');
  await expect(page.getByRole('button', { name: 'Today' })).toBeVisible();
  await quickActionsCard.getByLabel('Volume').fill('245');
  await quickActionsCard.getByLabel('Drink type').selectOption('3');
  await expect(quickActionsCard.getByText('0.90x hydration · 221 ml effective')).toBeVisible();
  await quickActionsCard.getByLabel('Drink type').selectOption('2');
  await expect(quickActionsCard.getByText('0.80x hydration · 196 ml effective')).toBeVisible();
  const customRow = quickActionsCard.locator('div.rounded-xl', { hasText: 'Custom' }).first();
  await expect(customRow.getByText('Built-in', { exact: true })).toBeVisible();
  await expect(customRow.getByRole('button', { name: 'Delete' })).toBeDisabled();

  await page.getByRole('button', { name: 'Today' }).click();
  await page.getByRole('button', { name: /Espresso/i }).click();

  await expect.poll(() => usedQuickActionId).toBe(5);
  await expect(page.getByText('Espresso logged.')).toBeVisible();
});

test('quick action switch hides and restores the action on Today', async ({ page }) => {
  const action = { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 };
  const payloads: unknown[] = [];

  await mockApi(page, (method, path) => {
    if (path === '/api/quick-actions' && method === 'GET') {
      return apiOk({ items: [action] });
    }

    return defaultApiResponse(method, path);
  });
  await page.route('**/api/quick-actions/1', async (route) => {
    const payload = JSON.parse(route.request().postData() ?? '{}');
    payloads.push(payload);
    Object.assign(action, payload);
    await fulfillJson(route, apiOk({ item: action }));
  });

  await page.goto('/');
  await expect(page.getByRole('button', { name: /^Sip/ })).toBeVisible();
  await page.getByRole('button', { name: 'Settings' }).click();
  const card = await openSettingsSection(page, 'Quick actions');
  const actionSwitch = card.getByRole('switch', { name: 'Sip enabled' });
  await actionSwitch.click();
  await expect(actionSwitch).not.toBeChecked();
  await expect(card.locator('.grayscale', { hasText: 'Sip' })).toBeVisible();
  await page.getByRole('button', { name: 'Today' }).click();
  await expect(page.getByRole('button', { name: /^Sip/ })).toHaveCount(0);

  await page.getByRole('button', { name: 'Settings' }).click();
  await openSettingsSection(page, 'Quick actions');
  await actionSwitch.click();
  await expect(actionSwitch).toBeChecked();
  await page.getByRole('button', { name: 'Today' }).click();
  await expect(page.getByRole('button', { name: /^Sip/ })).toBeVisible();
  expect(payloads).toEqual([{ is_enabled: 0 }, { is_enabled: 1 }]);
});

test('turning off a quick action warns when an NFC tag uses it', async ({ page }) => {
  const action = { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 };
  let updates = 0;

  await mockApi(page, (method, path) => {
    if (path === '/api/quick-actions' && method === 'GET') {
      return apiOk({ items: [action] });
    }
    if (path === '/api/nfc-tags' && method === 'GET') {
      return apiOk({ items: [{ id: 1, label: 'Desk tag', mode: 'confirmation_page', action_type: 'log_intake', quick_action_id: 1, is_enabled: 1 }] });
    }
    if (path === '/api/quick-actions/1' && method === 'PATCH') {
      updates += 1;
      action.is_enabled = 0;
      return apiOk({ item: action });
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/#/settings/drinks/actions');
  const card = page.getByRole('region', { name: 'Quick actions' });
  await expect(card.getByText('Used by NFC tag "Desk tag".')).toBeVisible();

  const messages: string[] = [];
  await page.exposeFunction('recordConfirm', (message: string) => { messages.push(message); });
  const answer = (value: boolean) => page.evaluate((result) => {
    window.confirm = (message) => {
      (window as unknown as { recordConfirm: (text?: string) => void }).recordConfirm(message);
      return result;
    };
  }, value);

  const actionSwitch = card.getByRole('switch', { name: 'Sip enabled' });
  await answer(false);
  await actionSwitch.click();
  await expect.poll(() => messages.length).toBe(1);
  expect(messages[0]).toContain('NFC tag "Desk tag" will show an error');
  await expect(actionSwitch).toBeChecked();
  expect(updates).toBe(0);

  await answer(true);
  await actionSwitch.click();
  await expect(actionSwitch).not.toBeChecked();
  await expect(card.getByText('NFC tag "Desk tag" cannot log while this is off.')).toBeVisible();

  const nfc = await openSettingsSection(page, 'NFC tags');
  await expect(nfc.getByText('Its quick action is off or deleted, so scanning shows an error.')).toBeVisible();
});

test('quick action container mode enforces exclusive payload and preview', async ({ page }) => {
  let quickActions = [
    { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 },
    { id: 4, label: 'Custom', volume_ml: null, drink_type_id: 1, container_id: null, icon: 'plus', color: '#334155', is_enabled: 1, sort_order: 40 },
  ];
  let createdPayload: Record<string, unknown> | null = null;

  await mockApi(page, (method, path) => {
    if (path === '/api/quick-actions' && method === 'GET') {
      return apiOk({ items: quickActions });
    }

    return defaultApiResponse(method, path);
  });

  await page.route('**/api/quick-actions', async (route) => {
    if (route.request().method() !== 'POST') {
      await route.fallback();
      return;
    }

    createdPayload = JSON.parse(route.request().postData() ?? '{}');
    quickActions = [
      ...quickActions,
      {
        id: 7,
        label: 'Bottle',
        volume_ml: null,
        drink_type_id: 1,
        container_id: 1,
        icon: 'bottle',
        color: '#1479f2',
        is_enabled: 1,
        sort_order: 50,
      },
    ];

    await fulfillJson(route, apiOk({ item: quickActions[quickActions.length - 1] }, 201));
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const quickActionsCard = await openSettingsSection(page, 'Quick actions');
  await quickActionsCard.getByRole('button', { name: 'New action' }).click();

  await quickActionsCard.getByLabel('Name').fill('Bottle');
  await quickActionsCard.getByRole('button', { name: 'Container' }).click();
  await expect(quickActionsCard.getByLabel('Volume')).toHaveCount(0);
  await expect(quickActionsCard.getByLabel('Container')).toBeVisible();
  await quickActionsCard.getByLabel('Drink type').selectOption('1');
  await quickActionsCard.getByLabel('Container').selectOption('1');
  await expect(quickActionsCard.getByText('1.00x hydration · 250 ml effective')).toBeVisible();
  await quickActionsCard.getByRole('button', { name: 'Create' }).click();

  await expect.poll(() => createdPayload).toMatchObject({
    label: 'Bottle',
    volume_ml: null,
    container_id: 1,
  });
  await expect(page.getByText('Quick action created.')).toBeVisible();
  await expect(quickActionsCard.getByText('Glass (250 ml)')).toBeVisible();
});

test('container management supports create edit delete flow', async ({ page }) => {
  let containers = [
    { id: 1, name: 'Glass', capacity_ml: 250, is_enabled: 1, sort_order: 10 },
  ];
  let createdPayload: Record<string, unknown> | null = null;
  let updatedPayload: Record<string, unknown> | null = null;

  await mockApi(page, (method, path) => {
    if (path === '/api/containers' && method === 'GET') {
      return apiOk({ items: containers });
    }

    if (path === '/api/containers' && method === 'POST') {
      createdPayload = { name: 'Mug', capacity_ml: 355, is_enabled: true };
      containers = [...containers, { id: 2, name: 'Mug', capacity_ml: 355, is_enabled: 1, sort_order: 20 }];
      return apiOk({ item: containers[containers.length - 1] }, 201);
    }

    if (path === '/api/containers/2' && method === 'PATCH') {
      updatedPayload = { name: 'Big Mug', capacity_ml: 400, is_enabled: true };
      containers = containers.map((item) => (item.id === 2 ? { ...item, name: 'Big Mug', capacity_ml: 400 } : item));
      return apiOk({ item: containers.find((item) => item.id === 2) });
    }

    if (path === '/api/containers/2' && method === 'DELETE') {
      containers = containers.filter((item) => item.id !== 2);
      return apiOk({ deleted: true });
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const containersCard = await openSettingsSection(page, 'Containers');

  await expect(containersCard.getByLabel('Name')).toHaveCount(0);
  await containersCard.getByRole('button', { name: 'New container' }).click();
  await containersCard.getByLabel('Name').fill('Mug');
  await containersCard.getByLabel('Container capacity').fill('355');
  await containersCard.getByRole('button', { name: 'Create' }).click();
  await expect(page.getByText('Container created.')).toBeVisible();
  await expect(containersCard.getByText('Mug')).toBeVisible();
  expect(createdPayload).toEqual({ name: 'Mug', capacity_ml: 355, is_enabled: true });

  await containersCard.getByRole('button', { name: 'Edit' }).last().click();
  await expect(containersCard.getByRole('button', { name: 'Save' })).toBeVisible();
  await expect(containersCard.getByLabel('Container capacity')).toBeFocused();
  await containersCard.getByLabel('Container capacity').click();
  await containersCard.getByLabel('Name').fill('Big Mug');
  await containersCard.getByLabel('Container capacity').fill('400');
  await containersCard.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Container saved.')).toBeVisible();
  await expect(containersCard.getByText('Big Mug')).toBeVisible();
  expect(updatedPayload).toEqual({ name: 'Big Mug', capacity_ml: 400, is_enabled: true });

  await containersCard.getByRole('button', { name: 'Delete' }).last().click(HOLD);
  await expect(page.getByText('Container deleted.')).toBeVisible();
});

test('container enabled false persists after save', async ({ page }) => {
  let containers = [
    { id: 1, name: 'Glass', capacity_ml: 250, is_enabled: 1, sort_order: 10 },
  ];
  let updatePayload: Record<string, unknown> | null = null;

  await mockApi(page, (method, path) => {
    if (path === '/api/containers' && method === 'GET') {
      return apiOk({ items: containers });
    }

    return defaultApiResponse(method, path);
  });

  await page.route('**/api/containers/1', async (route) => {
    updatePayload = JSON.parse(route.request().postData() ?? '{}');
    containers = [
      {
        id: 1,
        name: String(updatePayload.name ?? 'Glass'),
        capacity_ml: Number(updatePayload.capacity_ml ?? 250),
        is_enabled: updatePayload.is_enabled ? 1 : 0,
        sort_order: 10,
      },
    ];

    await fulfillJson(route, apiOk({ item: containers[0] }));
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const containersCard = await openSettingsSection(page, 'Containers');

  await containersCard.getByRole('button', { name: 'Edit' }).first().click();
  await containersCard.locator('input[type="checkbox"]').uncheck();
  await containersCard.getByRole('button', { name: 'Save' }).click();

  await expect.poll(() => updatePayload?.is_enabled).toBe(false);
  await expect(page.getByText('Container saved.')).toBeVisible();
  await expect(containersCard.getByText('Disabled')).toBeVisible();
});

test('nfc tag url clears on form change, and tags can be turned off and deleted', async ({ page }) => {
  let tags: Record<string, unknown>[] = [];
  await mockApi(page, (method, path) => {
    if (path === '/api/nfc-tags' && method === 'GET') {
      return apiOk({ items: tags });
    }
    if (path === '/api/nfc-tags' && method === 'POST') {
      tags = [{ id: 7, label: 'Desk glass', mode: 'dashboard_redirect', action_type: 'log_intake', quick_action_id: null, volume_ml: 250, drink_type_id: 1, is_enabled: 1, short_path: '/s/{token}' }];
      return apiOk({ item: { ...tags[0], short_url: 'https://water.test/s/abc' } }, 201);
    }
    if (path === '/api/nfc-tags/7' && method === 'PATCH') {
      tags = [{ ...tags[0], is_enabled: tags[0].is_enabled ? 0 : 1 }];
      return apiOk({ item: tags[0] });
    }
    if (path === '/api/nfc-tags/7/address' && method === 'POST') {
      return apiOk({ item: { ...tags[0], short_url: 'https://water.test/s/new' } });
    }
    if (path === '/api/nfc-tags/7' && method === 'DELETE') {
      tags = [];
      return apiOk({ deleted: true });
    }
    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const nfc = await openSettingsSection(page, 'NFC tags');
  await nfc.getByLabel('NFC mode').selectOption('dashboard_redirect');
  await expect(nfc.getByText('Runs the action, then opens the dashboard straight away.')).toBeVisible();
  await nfc.getByRole('button', { name: 'Create NFC tag' }).click();
  const address = page.getByRole('region', { name: 'Address of Desk glass' });
  await expect(address.getByLabel('Tag address')).toHaveValue('https://water.test/s/abc');
  await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
  await address.getByRole('button', { name: 'Copy' }).click();
  await expect(address.getByRole('button', { name: 'Copied' })).toBeVisible();
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe('https://water.test/s/abc');
  // Closes by itself shortly after copying.
  await expect(address).toHaveCount(0);
  await nfc.getByRole('button', { name: 'Create NFC tag' }).click();
  await expect(address).toBeVisible();
  await expect(nfc.getByText('Dashboard · Log · On')).toBeVisible();

  await nfc.getByLabel('NFC mode').selectOption('silent_log');
  await expect(address).toHaveCount(0);

  const newAddress = nfc.getByRole('button', { name: 'New address for Desk glass' });
  await newAddress.click({ delay: 200 });
  await expect(page.getByText('Keep holding to confirm: New address for Desk glass.')).toBeVisible();
  await expect(address).toHaveCount(0);
  await newAddress.click(HOLD);
  await expect(address.getByLabel('Tag address')).toHaveValue('https://water.test/s/new');
  await address.getByRole('button', { name: 'Close address' }).click();

  const tagSwitch = nfc.getByRole('switch', { name: 'Desk glass enabled' });
  await expect(tagSwitch).toBeChecked();
  await tagSwitch.click();
  await expect(tagSwitch).not.toBeChecked();
  await expect(nfc.locator('.grayscale', { hasText: 'Desk glass' })).toBeVisible();
  await expect(nfc.getByText('Dashboard · Log · Off')).toBeVisible();
  await tagSwitch.click();
  await expect(tagSwitch).toBeChecked();
  await expect(nfc.getByText('Dashboard · Log · On')).toBeVisible();

  const deleteTag = nfc.getByRole('button', { name: 'Delete Desk glass' });
  await deleteTag.click({ delay: 200 });
  await expect(page.getByText('Keep holding to confirm: Delete Desk glass.')).toBeVisible();
  await expect(nfc.getByText('Dashboard · Log · On')).toBeVisible();
  await deleteTag.focus();
  await page.keyboard.press('Enter', { delay: 1200 });
  await expect(nfc.getByText('Dashboard · Log · On')).toHaveCount(0);
});

test('nfc direct volume hides container and quick action mode inherits fields', async ({ page }) => {
  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const nfcCard = await openSettingsSection(page, 'NFC tags');

  await expect(nfcCard.getByRole('button', { name: 'Direct' })).toBeVisible();
  await expect(nfcCard.getByRole('button', { name: 'Container' })).toBeVisible();
  await expect(nfcCard.getByRole('button', { name: 'Quick' })).toBeVisible();
  await expect(nfcCard.getByText('Log a fixed amount.')).toBeVisible();
  await expect(nfcCard.getByLabel('NFC container')).toHaveCount(0);
  await nfcCard.getByRole('button', { name: 'Container' }).click();
  await expect(nfcCard.getByLabel('NFC container')).toBeVisible();
  await expect(nfcCard.getByText('Log one saved container.')).toBeVisible();
  await expect(nfcCard.getByLabel('NFC container').locator('option')).toHaveCount(1);
  await expect(nfcCard.getByLabel('NFC container').locator('option', { hasText: 'No container' })).toHaveCount(0);
  await nfcCard.getByRole('button', { name: 'Direct' }).click();
  await expect(nfcCard.getByLabel('NFC container')).toHaveCount(0);
  await nfcCard.getByRole('button', { name: 'Quick' }).click();
  await expect(nfcCard.getByText('Use a saved quick action.')).toBeVisible();
  await expect(nfcCard.getByLabel('NFC drink type')).toHaveCount(0);
});

test('drink type management supports create edit delete flow', async ({ page }) => {
  let drinkTypes = [
    { id: 1, name: 'Water', hydration_factor: 1, color: '#1479f2', is_default: 1 },
    { id: 2, name: 'Coffee', hydration_factor: 0.8, color: '#92400e', is_default: 0 },
    { id: 5, name: 'Electrolyte', hydration_factor: 1.1, color: '#059669', is_default: 0 },
  ];

  await mockApi(page, (method, path) => {
    if (path === '/api/drink-types' && method === 'GET') {
      return apiOk({ items: drinkTypes });
    }

    if (path === '/api/drink-types' && method === 'POST') {
      drinkTypes = [...drinkTypes, { id: 3, name: 'Juice', hydration_factor: 0.91, color: '#1479f2', is_default: 0 }];
      return apiOk({ item: drinkTypes[drinkTypes.length - 1] }, 201);
    }

    if (path === '/api/drink-types/3' && method === 'PATCH') {
      drinkTypes = drinkTypes.map((item) => (item.id === 3 ? { ...item, name: 'Fresh Juice', hydration_factor: 0.91 } : item));
      return apiOk({ item: drinkTypes.find((item) => item.id === 3) });
    }

    if (path === '/api/drink-types/3' && method === 'DELETE') {
      drinkTypes = drinkTypes.filter((item) => item.id !== 3);
      return apiOk({ deleted: true });
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  const drinkTypesCard = await openSettingsSection(page, 'Drink types');

  await drinkTypesCard.getByRole('button', { name: 'New drink type' }).click();
  await drinkTypesCard.getByLabel('Name').fill('Juice');
  await drinkTypesCard.getByLabel('Hydration factor').click();
  await drinkTypesCard.getByLabel('Hydration factor').fill('');
  await drinkTypesCard.getByLabel('Hydration factor').fill('0.91');
  await drinkTypesCard.getByRole('button', { name: 'Create' }).click();
  await expect(page.getByText('Drink type created.')).toBeVisible();
  await expect(drinkTypesCard.getByText('Juice')).toBeVisible();
  const juiceFactorBadge = drinkTypesCard.locator('span', { hasText: '0.91x' }).last();
  await expect(juiceFactorBadge).toBeVisible();
  await expect(juiceFactorBadge).toHaveClass(/amber/);
  await expect(drinkTypesCard.locator('span', { hasText: '1.10x' }).first()).toHaveClass(/emerald/);
  await expect(drinkTypesCard.getByText('Custom', { exact: true }).first()).toBeVisible();
  await expect(drinkTypesCard.getByText('Quick', { exact: true }).first()).toBeVisible();
  await expect(drinkTypesCard.getByRole('button', { name: 'Edit' }).last()).toBeVisible();
  await expect(drinkTypesCard.getByRole('button', { name: 'Delete' }).last()).toBeVisible();

  await drinkTypesCard.getByRole('button', { name: 'Edit' }).last().click();
  await expect(drinkTypesCard.getByRole('button', { name: 'Save' })).toBeVisible();
  await expect(drinkTypesCard.getByLabel('Name')).toBeFocused();
  await drinkTypesCard.getByLabel('Name').fill('Fresh Juice');
  await drinkTypesCard.getByLabel('Hydration factor').click();
  await drinkTypesCard.getByLabel('Hydration factor').fill('');
  await drinkTypesCard.getByLabel('Hydration factor').fill('0.91');
  await drinkTypesCard.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Drink type saved.')).toBeVisible();
  await expect(drinkTypesCard.getByText('Fresh Juice')).toBeVisible();

  await drinkTypesCard.getByRole('button', { name: 'Delete' }).last().click(HOLD);
  await expect(page.getByText('Drink type deleted.')).toBeVisible();
});

test('history range includes today', async ({ page }) => {
  const now = new Date();
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  const today = `${year}-${month}-${day}`;

  await mockApi(page, (method, path) => {
    if (path === '/api/history' && method === 'GET') {
      return apiOk({
        profile: {
          id: 1,
          display_name: 'Ismenos User',
          timezone: 'UTC',
          daily_target_ml: 2000,
          preferred_unit: 'ml',
          theme: 'system',
        },
        range: {
          start_date: today,
          end_date: today,
          timezone: 'UTC',
        },
        totals: {
          volume_ml: 245,
          effective_volume_ml: 245,
          target_ml: 2000,
          percent: 12,
        },
        days: [
          {
            date: today,
            target_ml: 2000,
            volume_ml: 245,
            effective_volume_ml: 245,
            percent: 12,
            event_count: 1,
          },
        ],
        events: [
          {
            id: 77,
            event_time: `${today}T10:00:00Z`,
            volume_ml: 245,
            effective_volume_ml: 245,
            drink_type_id: 1,
            drink_type_name: 'Water',
            hydration_factor: 1,
            source: 'manual',
            quick_action_label: null,
            undone_at: null,
          },
        ],
      });
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('navigation').getByRole('button', { name: 'History' }).click();
  await expect(page.locator('main').getByText('Today', { exact: true }).filter({ visible: true })).toBeVisible();
  await expect(page.getByText('245 ml').filter({ visible: true }).first()).toBeVisible();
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
  await page.getByRole('button', { name: /^Glass/ }).click();
  await expect(page.getByText('Glass logged.')).toBeVisible();

  await page.getByRole('button', { name: 'Undo last event' }).click(HOLD);
  await expect(page.getByText('Last event undone.')).toBeVisible();
});

test('push ui shows account subscribed but current device not subscribed', async ({ page }) => {
  await mockPushEnvironment(page, {
    permission: 'default',
    currentEndpoint: null,
  });

  await mockApi(page, (method, path) => {
    if (path === '/api/push-subscriptions') {
      return apiOk({
        items: [
          {
            id: 11,
            endpoint: 'https://push.example.test/other-device',
          },
        ],
      });
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await openSettingsSection(page, 'Push devices');

  await expect(page.getByText('Permission', { exact: true })).toBeVisible();
  await expect(page.getByText('Default', { exact: true }).filter({ visible: true })).toBeVisible();
  await expect(page.getByText('This device', { exact: true })).toBeVisible();
  await expect(page.getByText('Not subscribed', { exact: true })).toBeVisible();
  await expect(page.getByRole('list', { name: 'Your devices' }).getByRole('listitem')).toHaveCount(1);
  await expect(page.getByRole('button', { name: 'Subscribe this device', exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Unsubscribe this device' })).toHaveCount(0);
});

test('push ui shows current device subscribed and unsubscribe removes matching backend subscription only', async ({ page }) => {
  const currentEndpoint = 'https://push.example.test/current-device';
  let deletedId: number | null = null;
  let subscriptions = [
    { id: 7, endpoint: currentEndpoint },
    { id: 9, endpoint: 'https://push.example.test/other-device' },
  ];

  await mockPushEnvironment(page, {
    permission: 'granted',
    currentEndpoint,
  });

  await mockApi(page, (method, path) => {
    if (path === '/api/push-subscriptions' && method === 'GET') {
      return apiOk({ items: subscriptions });
    }

    if (path === '/api/push-subscriptions/7' && method === 'DELETE') {
      deletedId = 7;
      subscriptions = subscriptions.filter((item) => item.id !== 7);

      return apiOk({ deleted: true });
    }

    if (path === '/api/push-subscriptions/9' && method === 'DELETE') {
      deletedId = 9;
      subscriptions = subscriptions.filter((item) => item.id !== 9);

      return apiOk({ deleted: true });
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await openSettingsSection(page, 'Push devices');

  await expect(page.getByText('Granted')).toBeVisible();
  await expect(page.getByText('Subscribed', { exact: true })).toBeVisible();
  await expect(page.getByRole('list', { name: 'Your devices' }).getByRole('listitem')).toHaveCount(2);
  await expect(page.getByRole('listitem').filter({ hasText: 'This device' })).toHaveCount(1);
  await expect(page.getByRole('button', { name: 'Subscribe this device', exact: true })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Unsubscribe this device' })).toBeVisible();

  await page.getByRole('button', { name: 'Unsubscribe this device' }).click();

  await expect.poll(() => deletedId).toBe(7);
  await expect(page.getByText('Push notifications disabled on this device.').first()).toBeVisible();
});

test('push ui shows denied permission state', async ({ page }) => {
  await mockPushEnvironment(page, {
    permission: 'denied',
    requestPermissionResult: 'denied',
    currentEndpoint: null,
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await openSettingsSection(page, 'Push devices');

  await expect(page.getByText('Denied')).toBeVisible();
  await expect(page.getByText('Not subscribed', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Subscribe this device', exact: true })).toBeVisible();

  await page.getByRole('button', { name: 'Subscribe this device', exact: true }).click();
  await expect(page.getByText('Notification permission denied. Enable notifications in browser settings and try again.').first()).toBeVisible();
});

test('remove all devices deletes all backend subscriptions and unsubscribes current device', async ({ page }) => {
  const currentEndpoint = 'https://push.example.test/current-device';
  let deleteAllCalls = 0;
  let subscriptions = [
    { id: 7, endpoint: currentEndpoint },
    { id: 9, endpoint: 'https://push.example.test/other-device' },
  ];

  await mockPushEnvironment(page, {
    permission: 'granted',
    currentEndpoint,
  });

  await mockApi(page, (method, path) => {
    if (path === '/api/push-subscriptions' && method === 'GET') {
      return apiOk({ items: subscriptions });
    }

    if (path === '/api/push-subscriptions' && method === 'DELETE') {
      deleteAllCalls += 1;
      subscriptions = [];

      return apiOk({ deleted: true, count: 2 });
    }

    return defaultApiResponse(method, path);
  });

  await page.goto('/');
  await page.getByRole('button', { name: 'Settings' }).click();
  await openSettingsSection(page, 'Push devices');

  await expect(page.getByRole('list', { name: 'Your devices' }).getByRole('listitem')).toHaveCount(2);
  await expect(page.getByRole('button', { name: 'Remove all devices' })).toBeVisible();

  await page.getByRole('button', { name: 'Remove all devices' }).click(HOLD);

  await expect.poll(() => deleteAllCalls).toBe(1);
  await expect(page.getByText('All push subscriptions removed.').first()).toBeVisible();
  await expect(page.getByRole('list', { name: 'Your devices' })).toHaveCount(0);
  await expect(page.getByText('Not subscribed', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Subscribe this device', exact: true })).toBeVisible();
});

test('quick actions are rearranged by dragging or with the keyboard, without logging a drink', async ({ page }) => {
  const orders: number[][] = [];
  let logged = 0;
  let fail = false;
  await page.route('**/api/quick-actions/order', (route) => {
    orders.push(route.request().postDataJSON().ids);
    return fulfillJson(route, fail ? apiError(500, 'server_error', 'x') : apiOk({ reordered: true }));
  });
  await page.route('**/api/intake', (route) => { logged += 1; return route.fallback(); });
  await page.goto('/');
  const tiles = page.locator('[data-tile]');
  await expect(tiles.nth(1)).toBeVisible();
  const names = async () => (await tiles.allInnerTexts()).map((text) => text.split('\n')[0]);
  const before = await names();

  const from = (await tiles.nth(0).boundingBox())!;
  const to = (await tiles.nth(1).boundingBox())!;
  await page.mouse.move(from.x + 30, from.y + 30);
  await page.mouse.down();
  await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 8 });
  await page.mouse.up();
  await expect.poll(names).toEqual([before[1], before[0], ...before.slice(2)]);
  await expect.poll(() => orders.length).toBe(1);

  await tiles.nth(0).focus();
  await page.keyboard.press('Alt+ArrowRight');
  await expect.poll(names).toEqual(before);
  await expect.poll(() => orders.length).toBe(2);
  expect(logged).toBe(0);

  // A failed save puts the tiles back.
  fail = true;
  await tiles.nth(0).focus();
  await page.keyboard.press('Alt+ArrowRight');
  await expect.poll(() => orders.length).toBe(3);
  await expect.poll(names).toEqual(before);
});

test('undo needs a full hold, and Recent folds away by itself', async ({ page }) => {
  await page.clock.install();
  let undos = 0;
  page.on('request', (request) => { if (request.url().includes('undo')) undos += 1; });
  await page.goto('/');
  const recent = page.getByRole('button', { name: /^Recent/ });
  await recent.click();
  await expect(recent).toHaveAttribute('aria-expanded', 'true');
  await page.mouse.move(0, 0);
  await page.evaluate(() => (document.activeElement as HTMLElement).blur());
  await page.clock.fastForward(13_000);
  await expect(recent).toHaveAttribute('aria-expanded', 'false');

  const undo = page.getByRole('button', { name: 'Undo last event' });
  await undo.hover();
  await page.mouse.down();
  await page.clock.fastForward(300);
  await page.mouse.up();
  await page.clock.fastForward(2_000);
  expect(undos).toBe(0);
  await page.mouse.down();
  await page.clock.fastForward(1_200);
  await expect(undo.getByText('Undone')).toBeVisible();
  await page.mouse.up();
  await expect.poll(() => undos).toBe(1);
});

test('phone tab bar shrinks, hides on scroll down and returns on scroll up', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 600 });
  await page.goto('/#/settings/notifications/schedule');
  const bar = page.locator('.phone-nav');
  await expect(page.getByRole('region', { name: 'Schedule' })).toBeVisible();
  await expect(bar).toHaveAttribute('data-size', 'full');
  await page.evaluate(() => window.scrollTo(0, 60));
  await expect(bar).toHaveAttribute('data-size', 'compact');
  await page.evaluate(() => window.scrollTo(0, 400));
  await expect(bar).toHaveAttribute('data-size', 'hidden');
  await page.evaluate(() => window.scrollTo(0, 360));
  await expect(bar).toHaveAttribute('data-size', 'full');
});

test('clock picks hours, any minute by dragging, and works from the keyboard', async ({ page }) => {
  await page.goto('/#/settings/notifications/schedule');
  const section = page.getByRole('region', { name: 'Schedule' });
  const field = section.getByRole('button', { name: /^From \d/ });
  await field.click();
  await page.waitForTimeout(350);
  await section.getByRole('button', { name: 'From hour 00' }).click();
  await expect(field).toHaveText(/00:00/);

  // Moves to the minutes by itself; dragging reaches 37, which is not printed on the face.
  const face = section.locator('.clock-face').first();
  await face.evaluate((element) => element.scrollIntoView({ block: 'center' }));
  const box = (await face.boundingBox())!;
  const at = (minute: number) => {
    const angle = (minute / 60) * 2 * Math.PI;
    return [box.x + box.width / 2 + Math.sin(angle) * box.width * 0.41, box.y + box.height / 2 - Math.cos(angle) * box.height * 0.41] as const;
  };
  await page.mouse.move(...at(15));
  await page.mouse.down();
  await page.mouse.move(...at(30));
  await page.mouse.move(...at(37));
  await page.mouse.up();
  await expect(field).toHaveText(/00:37/);
  await section.getByRole('button', { name: /^From hours/ }).focus();
  await page.keyboard.press('Enter');
  await page.keyboard.press('ArrowDown');
  await expect(field).toHaveText(/23:37/);
});

test('send test says whether the message reached this device', async ({ page }) => {
  const endpoint = 'https://push.example.test/device-current';
  await page.clock.install();
  await mockPushEnvironment(page, { permission: 'granted', currentEndpoint: endpoint });
  await page.addInitScript(() => {
    const events = new EventTarget();
    Object.assign(navigator.serviceWorker, {
      addEventListener: events.addEventListener.bind(events),
      removeEventListener: events.removeEventListener.bind(events),
    });
    Object.assign(window, { pushArrives: () => events.dispatchEvent(new MessageEvent('message', { data: { type: 'push-shown', tag: 'test' } })) });
  });
  await page.route('**/api/notification-rules**', (route) => fulfillJson(route, apiOk(route.request().url().endsWith('/test')
    ? { sent: 1, failed: 0, problem: null }
    : { items: [{ id: 5, type: 'daily_summary', target_id: null, send_time: '21:00:00', end_time: null, interval_minutes: null, timezone: null, enabled: true, last_sent_at: null, last_failed_at: null, problem: null }] })));
  let known = true;
  await page.route('**/api/push-subscriptions', (route) => fulfillJson(route, apiOk({
    items: [{ id: 7, endpoint: known ? endpoint : 'https://push.example.test/phone', user_agent: null, created_at: null, updated_at: null }],
  })));
  await page.goto('/#/settings/notifications/schedule');
  const send = page.getByRole('button', { name: 'Send test' });

  let answered = page.waitForResponse('**/notification-rules/5/test');
  await send.click();
  await answered;
  await page.evaluate(() => (window as unknown as { pushArrives: () => void }).pushArrives());
  await expect(page.getByText(/The test arrived on this device/)).toBeVisible();

  answered = page.waitForResponse('**/notification-rules/5/test');
  await send.click();
  await answered;
  await expect(send).toBeEnabled();
  await page.clock.fastForward(21_000);
  await expect(page.getByText(/has not arrived in this browser/)).toBeVisible();

  // The browser still holds a subscription, but the server only knows the phone.
  known = false;
  await page.reload();
  await send.click();
  await expect(page.getByText(/This browser is not subscribed/)).toBeVisible();
});

test('tag address notice opens from the info button', async ({ page }) => {
  await page.goto('/#/settings/nfc');
  await expect(page.getByText(/shown only once/)).toHaveCount(0);
  await page.getByRole('button', { name: 'About tag addresses' }).click();
  await expect(page.getByRole('dialog', { name: 'Tag addresses' }).getByText(/shown only once/)).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('profile button opens the profile on a tap and logs out only on a full hold', async ({ page }) => {
  await page.clock.install();
  let logouts = 0;
  await page.route('**/logout', (route) => {
    logouts += 1;
    return route.fulfill({ contentType: 'text/html', body: '<h1>Signed out</h1>' });
  });
  await page.goto('/');
  const button = page.getByRole('button', { name: 'Your profile' });

  // Let go halfway: neither action runs.
  await button.hover();
  await page.mouse.down();
  await expect(button).toHaveAttribute('data-holding', 'true');
  await page.clock.fastForward(600);
  await page.mouse.up();
  await page.clock.fastForward(2_000);
  await expect(page.getByRole('heading', { name: 'Today', level: 1 })).toBeVisible();

  await button.click();
  await expect(page).toHaveURL(/settings\/profile/);
  await page.goBack();
  await button.focus();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/settings\/profile/);
  expect(logouts).toBe(0);

  await button.hover();
  await page.mouse.down();
  await expect(button).toHaveAttribute('data-holding', 'true');
  await page.clock.fastForward(1_000);
  await expect(page.getByRole('heading', { name: 'Signed out' })).toBeVisible();
  expect(logouts).toBe(1);
});
