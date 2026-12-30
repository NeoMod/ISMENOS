import { computed, ref } from 'vue';
import { api, type Account, type Container, type DrinkType, type IntakeEvent, type NfcTag, type Profile, type QuickAction, type StatsPayload } from './api';
import { hydrationFactorLabel, hydrationFactorValue, isoDate } from './format';
import { errorMessage, flagValue, normalizedId } from './forms';
import { quickIcon } from './icons';

export type ToastTone = 'success' | 'error' | 'warning';
export type ToastItem = { id: number; tone: ToastTone; message: string };
export const DEFAULT_HISTORY_RANGE_DAYS = 7;
export const loading = ref(true);
export const historyLoading = ref(false);
export const savingAction = ref<string | null>(null);
export const error = ref('');
export const systemDark = ref(window.matchMedia('(prefers-color-scheme: dark)').matches);
export const toasts = ref<ToastItem[]>([]);
export const toastTimers = new Map<number, number>();
export let nextToastId = 0;

export const profile = ref<Profile>({
  id: 1,
  display_name: '',
  timezone: 'UTC',
  daily_target_ml: 2000,
  preferred_unit: 'ml',
  theme: 'system',
});

export const account = ref<Account>({ login_name: '', is_admin: false });
export const today = ref<StatsPayload>(emptyStats());
export const history = ref<StatsPayload>(emptyStats());
export const historyRangeDays = ref(DEFAULT_HISTORY_RANGE_DAYS);
export const statsRangeDays = ref(7);
export const statsLoading = ref(false);
export const stats = ref<StatsPayload>(emptyStats());

export const quickActions = ref<QuickAction[]>([
  { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 },
  { id: 2, label: 'Glass', volume_ml: 250, drink_type_id: 1, container_id: null, icon: 'glass-water', color: '#14a673', is_enabled: 1, sort_order: 20 },
  { id: 3, label: 'Bottle', volume_ml: 500, drink_type_id: 1, container_id: null, icon: 'bottle', color: '#d99027', is_enabled: 1, sort_order: 30 },
  { id: 4, label: 'Custom', volume_ml: null, drink_type_id: 1, container_id: null, icon: 'plus', color: '#334155', is_enabled: 1, sort_order: 40 },
]);

export const drinkTypes = ref<DrinkType[]>([{ id: 1, name: 'Water', hydration_factor: 1, color: '#1479f2', is_default: 1 }]);
export const containers = ref<Container[]>([]);
export const nfcTags = ref<NfcTag[]>([]);
export const customOpen = ref(false);
export const customVolume = ref(300);
export const customDrinkTypeId = ref<number | null>(1);
export const customContainerId = ref<number | null>(null);
export const createdNfcTag = ref<NfcTag | null>(null);
export const isDark = computed(() => profile.value.theme === 'dark' || (profile.value.theme === 'system' && systemDark.value));
export const isSaving = computed(() => savingAction.value !== null);
export const quickActionsSorted = computed(() => quickActions.value.slice().sort((left, right) => left.sort_order - right.sort_order || left.id - right.id));
export const activeQuickActions = computed(() => quickActionsSorted.value.filter((item) => flagValue(item.is_enabled)));
export const enabledContainers = computed(() => containers.value.filter((item) => flagValue(item.is_enabled) && item.capacity_ml));

export const defaultDrinkTypeId = computed(() => {
  const explicitDefault = drinkTypes.value.find((item) => flagValue(item.is_default));
  if (explicitDefault) {
    return normalizedId(explicitDefault.id);
  }

  const water = drinkTypes.value.find((item) => item.name.trim().toLowerCase() === 'water');
  return normalizedId(water?.id ?? drinkTypes.value[0]?.id ?? null);
});

export const drinkTypesMissing = computed(() => drinkTypes.value.length === 0);
export const fallbackDrinkType = computed(() => findDrinkType(defaultDrinkTypeId.value));

export function showToast(tone: ToastTone, message: string, duration = 4000) {
  const id = nextToastId += 1;
  toasts.value = [...toasts.value, { id, tone, message }];

  const timerId = window.setTimeout(() => dismissToast(id), duration);
  toastTimers.set(id, timerId);
}

export function dismissToast(id: number) {
  const timerId = toastTimers.get(id);
  if (timerId !== undefined) {
    window.clearTimeout(timerId);
    toastTimers.delete(id);
  }

  toasts.value = toasts.value.filter((toast) => toast.id !== id);
}

export function isPending(action: string): boolean {
  return savingAction.value === action;
}

export function findDrinkType(drinkTypeId: number | string | null | undefined) {
  const targetId = normalizedId(drinkTypeId);
  return drinkTypes.value.find((item) => normalizedId(item.id) === targetId) ?? null;
}

export function findContainer(containerId: number | string | null | undefined) {
  const targetId = normalizedId(containerId);
  return containers.value.find((item) => normalizedId(item.id) === targetId) ?? null;
}

export function findQuickAction(quickActionId: number | string | null | undefined) {
  const targetId = normalizedId(quickActionId);
  return quickActions.value.find((item) => normalizedId(item.id) === targetId) ?? null;
}

export function drinkTypeName(drinkTypeId: number | null | undefined, fallback = 'Water') {
  return findDrinkType(drinkTypeId)?.name ?? fallback;
}

export function effectiveVolumeLabel(volumeMl: number, factor: number) {
  const effectiveMl = Math.round(Math.max(volumeMl, 0) * factor);
  return `${formatVolume(effectiveMl)} effective`;
}

export function isBuiltInCustomQuickAction(action: QuickAction) {
  // TODO: switch to backend-provided immutable flag when quick actions expose one.
  return action.label.trim().toLowerCase() === 'custom'
    && action.volume_ml === null
    && (action.icon ?? '').trim().toLowerCase() === 'plus';
}

export function actionIcon(action: QuickAction) {
  return quickIcon(action, findContainer(action.container_id), drinkTypeName(action.drink_type_id));
}

export function quickActionSubtitle(action: QuickAction) {
  const container = findContainer(action.container_id);
  if (container?.capacity_ml) {
    return `${container.name} (${formatVolume(container.capacity_ml)})`;
  }

  if (action.volume_ml) {
    return formatVolume(action.volume_ml);
  }

  return 'Custom amount';
}

export function eventMeta(event: IntakeEvent) {
  const parts = [drinkTypeName(event.drink_type_id, event.drink_type_name || 'Water')];

  if (hydrationFactorValue(event.hydration_factor) !== 1) {
    parts.push(hydrationFactorLabel(event.hydration_factor));
  }

  if (event.container_name) {
    parts.push(event.container_name);
  }

  return parts.join(' · ');
}

export function emptyStats(): StatsPayload {
  const todayDate = isoDate(new Date());

  return {
    profile: profile.value,
    range: { start_date: todayDate, end_date: todayDate, timezone: profile.value.timezone || 'UTC' },
    totals: { volume_ml: 0, effective_volume_ml: 0, target_ml: profile.value.daily_target_ml || 2000, percent: 0 },
    days: [],
    events: [],
  };
}

export function historyQuery(days: number): { start: string; end: string } {
  const end = new Date();
  end.setHours(0, 0, 0, 0);

  const start = new Date(end);
  start.setDate(start.getDate() - Math.max(days - 1, 0));

  return {
    start: isoDate(start),
    end: isoDate(end),
  };
}

export async function loadAll() {
  loading.value = true;
  error.value = '';

  try {
    const [me, todayData, historyData, statsData, actions, drinks, containerData, tags] = await Promise.all([
      api.me(),
      api.today(),
      api.history(historyQuery(historyRangeDays.value)),
      fetchStats(statsRangeDays.value),
      api.quickActions(),
      api.drinkTypes(),
      api.containers(),
      api.nfcTags(),
    ]);
    profile.value = me.profile;
    account.value = me.account;
    today.value = todayData;
    history.value = historyData;
    stats.value = statsData;
    quickActions.value = actions.items.length ? actions.items : quickActions.value;
    drinkTypes.value = drinks.items.length ? drinks.items : drinkTypes.value;
    containers.value = containerData.items;
    nfcTags.value = tags.items;
    customDrinkTypeId.value = defaultDrinkTypeId.value;
  } catch (caught) {
    error.value = errorMessage(caught);
  } finally {
    loading.value = false;
  }
}

export async function loadHistory(days = historyRangeDays.value) {
  historyLoading.value = true;

  try {
    historyRangeDays.value = days;
    history.value = await api.history(historyQuery(days));
  } finally {
    historyLoading.value = false;
  }
}

// The weekly endpoint ends on today in the profile's timezone; longer ranges use the device's date, like History.
function fetchStats(days: number) {
  return days === 7 ? api.weekly() : api.history(historyQuery(days));
}

export async function loadStats(days: number) {
  statsLoading.value = true;

  try {
    stats.value = await fetchStats(days);
    statsRangeDays.value = days;
  } catch (caught) {
    showToast('error', errorMessage(caught));
  } finally {
    statsLoading.value = false;
  }
}

export async function refreshStats() {
  const [todayData, historyData, statsData] = await Promise.all([
    api.today(),
    api.history(historyQuery(historyRangeDays.value)),
    fetchStats(statsRangeDays.value),
  ]);
  today.value = todayData;
  history.value = historyData;
  stats.value = statsData;
}

export async function runMutation(
  action: string,
  task: () => Promise<void>,
  options: {
    successMessage?: string;
    onError?: (caught: unknown) => boolean;
  } = {},
): Promise<boolean> {
  if (savingAction.value !== null) {
    return false;
  }

  savingAction.value = action;
  error.value = '';

  try {
    await task();
    if (options.successMessage) {
      showToast('success', options.successMessage);
    }
    return true;
  } catch (caught) {
    const handled = options.onError?.(caught) === true;
    if (!handled) {
      showToast('error', errorMessage(caught));
    }
    return false;
  } finally {
    savingAction.value = null;
  }
}

export function formatVolume(value: number) {
  if (profile.value.preferred_unit === 'oz') {
    return `${Math.round(value / 29.5735)} oz`;
  }

  return `${value.toLocaleString()} ml`;
}
