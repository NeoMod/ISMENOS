import { expect, test, type Page } from '@playwright/test';

async function mockApi(page: Page): Promise<void> {
  await page.route('**/api/**', async (route) => {
    const url = new URL(route.request().url());
    const path = url.pathname;

    if (path === '/api/me') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: {
            profile: {
              id: 1,
              display_name: 'Ismenos User',
              timezone: 'UTC',
              daily_target_ml: 2000,
              preferred_unit: 'ml',
              theme: 'system',
            },
          },
        }),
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

      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: today,
        }),
      });
    }

    if (path === '/api/quick-actions') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: {
            items: [
              { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 },
              { id: 2, label: 'Glass', volume_ml: 250, drink_type_id: 1, container_id: null, icon: 'glass-water', color: '#14a673', is_enabled: 1, sort_order: 20 },
              { id: 3, label: 'Bottle', volume_ml: 500, drink_type_id: 1, container_id: null, icon: 'bottle', color: '#d99027', is_enabled: 1, sort_order: 30 },
              { id: 4, label: 'Custom', volume_ml: null, drink_type_id: 1, container_id: null, icon: 'plus', color: '#334155', is_enabled: 1, sort_order: 40 },
            ],
          },
        }),
      });
    }

    if (path === '/api/drink-types') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: {
            items: [
              { id: 1, name: 'Water', hydration_factor: 1, color: '#1479f2', is_default: 1 },
            ],
          },
        }),
      });
    }

    if (path === '/api/containers') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: {
            items: [
              { id: 1, name: 'Glass', capacity_ml: 250, is_enabled: 1, sort_order: 10 },
            ],
          },
        }),
      });
    }

    if (path === '/api/nfc-tags') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: {
            items: [
              { id: 1, label: 'Desk glass', mode: 'confirmation_page', action_type: 'log_intake', is_enabled: 1 },
            ],
          },
        }),
      });
    }

    if (path === '/api/push/config') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: {
            enabled: true,
            public_key: 'BOr7i27L4exampleFakePublicKeyForSmoke1234567890abcd',
            default_icon_url: 'http://127.0.0.1:4173/icon.svg',
            default_badge_url: 'http://127.0.0.1:4173/icon.svg',
            default_click_url: 'http://127.0.0.1:4173/app/',
          },
        }),
      });
    }

    if (path === '/api/push-subscriptions') {
      return route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          ok: true,
          data: {
            items: [],
          },
        }),
      });
    }

    return route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({
        ok: true,
        data: {},
      }),
    });
  });
}

test.beforeEach(async ({ page }) => {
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
