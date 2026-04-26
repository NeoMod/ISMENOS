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
type ApiErrorKind = 'auth' | 'csrf' | 'validation' | 'network' | 'not_found' | 'rate_limit' | 'gone' | 'server' | 'unknown';

const DEFAULT_CSRF_HEADER = 'X-CSRF-TOKEN';
const DEFAULT_CSRF_COOKIE = 'ismenos_csrf_cookie';
const REQUEST_TIMEOUT_MS = 10_000;
const GENERIC_ERROR_MESSAGE = 'Something went wrong. Try again.';
const NETWORK_ERROR_MESSAGE = 'Cannot reach server. Check connection.';
const SESSION_EXPIRED_MESSAGE = 'Session expired. Please refresh or login again.';

export class ApiError extends Error {
  status: number;
  code: string;
  kind: ApiErrorKind;
  detail: string;

  constructor(status: number, code: string, kind: ApiErrorKind, message: string, detail = '') {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.kind = kind;
    this.detail = detail;
  }
}

export function isApiError(value: unknown): value is ApiError {
  return value instanceof ApiError;
}

export function toApiError(value: unknown): ApiError {
  if (value instanceof ApiError) {
    return value;
  }

  if (value instanceof Error) {
    return new ApiError(0, 'unknown_error', 'unknown', GENERIC_ERROR_MESSAGE, value.message);
  }

  return new ApiError(0, 'unknown_error', 'unknown', GENERIC_ERROR_MESSAGE);
}

function csrfMeta(name: string): string | null {
  return document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)?.content ?? null;
}

function readCookie(name: string): string | null {
  const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = document.cookie.match(new RegExp(`(?:^|; )${escaped}=([^;]*)`));

  return match ? decodeURIComponent(match[1]) : null;
}

function safeErrorMessage(status: number, code: string): { kind: ApiErrorKind; message: string } {
  if (status === 401 || code === 'unauthenticated') {
    return { kind: 'auth', message: 'Authentication required.' };
  }

  if (status === 403 || code === 'csrf_failed') {
    return { kind: 'csrf', message: SESSION_EXPIRED_MESSAGE };
  }

  if (status === 422 || code === 'validation_error') {
    return { kind: 'validation', message: 'Please check highlighted fields and try again.' };
  }

  if (status === 404 || code === 'not_found') {
    return { kind: 'not_found', message: 'Requested item was not found.' };
  }

  if (status === 410 || code === 'gone') {
    return { kind: 'gone', message: 'This action is no longer available.' };
  }

  if (status === 429) {
    return { kind: 'rate_limit', message: 'Too many requests. Try again later.' };
  }

  if (status >= 500 || code === 'server_error') {
    return { kind: 'server', message: GENERIC_ERROR_MESSAGE };
  }

  return { kind: 'unknown', message: GENERIC_ERROR_MESSAGE };
}

function redirectToLogin() {
  window.location.assign('/login');
}

async function parseEnvelope<T>(response: Response): Promise<Envelope<T> | null> {
  const text = await response.text();
  if (text.trim() === '') {
    return null;
  }

  try {
    return JSON.parse(text) as Envelope<T>;
  } catch {
    return null;
  }
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const method = (options.method ?? 'GET').toUpperCase();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
    ...(options.headers as Record<string, string> | undefined),
  };

  if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
    const csrfHeader = csrfMeta('ismenos-csrf-header') ?? DEFAULT_CSRF_HEADER;
    const csrfCookie = csrfMeta('ismenos-csrf-cookie') ?? DEFAULT_CSRF_COOKIE;
    const csrfToken = csrfCookie ? readCookie(csrfCookie) : null;

    if (csrfHeader && csrfToken) {
      headers[csrfHeader] = csrfToken;
    }
  }

  const controller = new AbortController();
  const timeoutId = window.setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);

  let response: Response;
  try {
    response = await fetch(path, {
      credentials: 'same-origin',
      headers,
      ...options,
      signal: controller.signal,
    });
  } catch (caught) {
    if (caught instanceof DOMException && caught.name === 'AbortError') {
      throw new ApiError(0, 'network_timeout', 'network', NETWORK_ERROR_MESSAGE);
    }

    throw new ApiError(0, 'network_error', 'network', NETWORK_ERROR_MESSAGE);
  } finally {
    window.clearTimeout(timeoutId);
  }

  const payload = await parseEnvelope<T>(response);

  if (response.status === 401) {
    redirectToLogin();
    throw new ApiError(401, payload?.ok === false ? payload.error.code : 'unauthenticated', 'auth', 'Authentication required.', payload?.ok === false ? payload.error.message : '');
  }

  if (!response.ok || payload?.ok === false || payload === null) {
    const code = payload?.ok === false ? payload.error.code : `http_${response.status}`;
    const detail = payload?.ok === false ? payload.error.message : '';
    const safe = safeErrorMessage(response.status, code);
    throw new ApiError(response.status, code, safe.kind, safe.message, detail);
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
