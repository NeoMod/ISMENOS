export type Profile = {
  id: number;
  display_name: string;
  timezone: string;
  daily_target_ml: number;
  preferred_unit: 'ml' | 'oz';
  theme: 'light' | 'dark' | 'system';
};

export type IntakeEvent = {
  id: number;
  event_time: string;
  volume_ml: number;
  effective_volume_ml: number;
  drink_type_id: number | null;
  drink_type_name?: string | null;
  hydration_factor: string | number;
  source: string;
  container_name?: string | null;
  quick_action_label?: string | null;
  note?: string | null;
  undo_of_event_id?: number | null;
  undone_at?: string | null;
};

export type DaySummary = {
  date: string;
  target_ml: number;
  volume_ml: number;
  effective_volume_ml: number;
  percent: number;
  event_count: number;
};

export type StatsPayload = {
  profile: Profile;
  range: { start_date: string; end_date: string; timezone: string };
  totals: { volume_ml: number; effective_volume_ml: number; target_ml: number; percent: number };
  days: DaySummary[];
  events: IntakeEvent[];
};

export type QuickAction = {
  id: number;
  label: string;
  volume_ml: number | null;
  drink_type_id: number | null;
  container_id: number | null;
  icon: string;
  color: string;
  is_enabled: number;
  sort_order: number;
};

export type DrinkType = {
  id: number;
  name: string;
  hydration_factor: string | number;
  color: string;
  is_default: number;
};

export type Container = {
  id: number;
  name: string;
  capacity_ml: number | null;
  is_enabled: number;
};

export type NfcTag = {
  id: number;
  label: string;
  action_type: string;
  mode: string;
  quick_action_id: number | null;
  volume_ml: number | null;
  is_enabled: number;
  short_path: string;
  short_url?: string;
  token?: string;
};

export type PushConfig = {
  enabled: boolean;
  public_key: string;
  default_icon_url: string;
  default_badge_url: string;
  default_click_url: string;
};

export type PushSubscriptionItem = {
  id: number;
  endpoint: string;
  user_agent?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
};

type Envelope<T> = { ok: true; data: T } | { ok: false; error: { code: string; message: string } };

function csrfMeta(name: string): string | null {
  return document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)?.content ?? null;
}

function readCookie(name: string): string | null {
  const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = document.cookie.match(new RegExp(`(?:^|; )${escaped}=([^;]*)`));

  return match ? decodeURIComponent(match[1]) : null;
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const method = (options.method ?? 'GET').toUpperCase();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    ...(options.headers as Record<string, string> | undefined),
  };

  if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
    const csrfHeader = csrfMeta('ismenos-csrf-header');
    const csrfCookie = csrfMeta('ismenos-csrf-cookie');
    const csrfToken = csrfCookie ? readCookie(csrfCookie) : null;

    if (csrfHeader && csrfToken) {
      headers[csrfHeader] = csrfToken;
    }
  }

  const response = await fetch(path, {
    credentials: 'same-origin',
    headers,
    ...options,
  });

  if (response.status === 401) {
    window.location.assign('/login');
    throw new Error('Authentication required.');
  }

  const payload = (await response.json()) as Envelope<T>;

  if (!response.ok || !payload.ok) {
    const message = payload.ok ? `Request failed: ${response.status}` : payload.error.message;
    throw new Error(message);
  }

  return payload.data;
}

export const api = {
  me: () => request<{ profile: Profile }>('/api/me'),
  updateMe: (payload: Partial<Profile>) => request<{ profile: Profile }>('/api/me', { method: 'PATCH', body: JSON.stringify(payload) }),
  today: () => request<StatsPayload>('/api/today'),
  history: () => request<StatsPayload>('/api/history'),
  weekly: () => request<StatsPayload>('/api/stats/weekly'),
  monthly: () => request<StatsPayload>('/api/stats/monthly'),
  logIntake: (payload: Record<string, unknown>) => request<{ event: IntakeEvent }>('/api/intake', { method: 'POST', body: JSON.stringify(payload) }),
  undo: (id: number) => request<{ event: IntakeEvent }>(`/api/intake/${id}/undo`, { method: 'POST' }),
  quickActions: () => request<{ items: QuickAction[] }>('/api/quick-actions'),
  drinkTypes: () => request<{ items: DrinkType[] }>('/api/drink-types'),
  containers: () => request<{ items: Container[] }>('/api/containers'),
  nfcTags: () => request<{ items: NfcTag[] }>('/api/nfc-tags'),
  createNfcTag: (payload: Record<string, unknown>) => request<{ item: NfcTag }>('/api/nfc-tags', { method: 'POST', body: JSON.stringify(payload) }),
  pushConfig: () => request<PushConfig>('/api/push/config'),
  pushSubscriptions: () => request<{ items: PushSubscriptionItem[] }>('/api/push-subscriptions'),
  createPushSubscription: (payload: Record<string, unknown>) => request<{ item: PushSubscriptionItem }>('/api/push-subscriptions', { method: 'POST', body: JSON.stringify(payload) }),
  deletePushSubscription: (id: number) => request<{ deleted: boolean }>(`/api/push-subscriptions/${id}`, { method: 'DELETE' }),
};
