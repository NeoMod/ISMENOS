<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
  BarChart3,
  ChevronRight,
  CupSoda,
  Download,
  Droplet,
  Bell,
  History,
  Home,
  Milk,
  Moon,
  Plus,
  Radio,
  Save,
  Settings,
  Sun,
  Trash2,
  Undo2,
  UserRound,
} from 'lucide-vue-next';
import { api, toApiError, type Container, type DrinkType, type IntakeEvent, type NfcTag, type NotificationRule, type NotificationTarget, type Profile, type PushConfig, type PushSubscriptionItem, type QuickAction, type StatsPayload } from './api';
import ToastStack from './components/ToastStack.vue';
import ProgressRing from './components/ProgressRing.vue';
import WeeklyChart from './components/WeeklyChart.vue';

type Tab = 'today' | 'history' | 'stats' | 'settings';
type PushPermissionState = NotificationPermission | 'unsupported';
type RuleDelivery = 'push' | 'apprise';
type ToastTone = 'success' | 'error' | 'info';
type ToastItem = { id: number; tone: ToastTone; message: string };
type FieldErrors = Record<string, string>;
const DEFAULT_HISTORY_RANGE_DAYS = 7;
const HISTORY_RANGE_OPTIONS = [7, 14, 30];

const activeTab = ref<Tab>('today');
const loading = ref(true);
const historyLoading = ref(false);
const savingAction = ref<string | null>(null);
const error = ref('');
const systemDark = ref(false);
const toasts = ref<ToastItem[]>([]);
const toastTimers = new Map<number, number>();

let nextToastId = 0;

const profile = ref<Profile>({
  id: 1,
  display_name: 'Ismenos User',
  timezone: 'UTC',
  daily_target_ml: 2000,
  preferred_unit: 'ml',
  theme: 'system',
});

const today = ref<StatsPayload>(demoStats());
const history = ref<StatsPayload>(demoStats());
const historyRangeDays = ref(DEFAULT_HISTORY_RANGE_DAYS);
const weekly = ref<StatsPayload>(demoStats());
const quickActions = ref<QuickAction[]>([
  { id: 1, label: 'Sip', volume_ml: 100, drink_type_id: 1, container_id: null, icon: 'sip', color: '#1479f2', is_enabled: 1, sort_order: 10 },
  { id: 2, label: 'Glass', volume_ml: 250, drink_type_id: 1, container_id: null, icon: 'glass-water', color: '#14a673', is_enabled: 1, sort_order: 20 },
  { id: 3, label: 'Bottle', volume_ml: 500, drink_type_id: 1, container_id: null, icon: 'bottle', color: '#d99027', is_enabled: 1, sort_order: 30 },
  { id: 4, label: 'Custom', volume_ml: null, drink_type_id: 1, container_id: null, icon: 'plus', color: '#334155', is_enabled: 1, sort_order: 40 },
]);
const drinkTypes = ref<DrinkType[]>([{ id: 1, name: 'Water', hydration_factor: 1, color: '#1479f2', is_default: 1 }]);
const containers = ref<Container[]>([]);
const nfcTags = ref<NfcTag[]>([]);
const pushConfig = ref<PushConfig | null>(null);
const pushSubscriptions = ref<PushSubscriptionItem[]>([]);
const pushDeviceSubscription = ref<PushSubscription | null>(null);
const notificationTargets = ref<NotificationTarget[]>([]);
const notificationRules = ref<NotificationRule[]>([]);
const pushLoading = ref(false);
const pushError = ref('');
const pushNotice = ref('');
const pushSupported = ref(false);
const pushPermission = ref<PushPermissionState>('unsupported');
const notificationSettingsLoading = ref(false);
const notificationSettingsError = ref('');

const customOpen = ref(false);
const customVolume = ref(300);
const customDrinkTypeId = ref<number | null>(1);
const customContainerId = ref<number | null>(null);
const customNote = ref('');

const nfcForm = ref({
  label: 'Desk glass',
  mode: 'confirmation_page',
  action_type: 'log_intake',
  quick_action_id: null as number | null,
  volume_ml: 250,
  custom_url: '',
});
const createdNfcUrl = ref('');
const profileErrors = ref<FieldErrors>({});
const nfcErrors = ref<FieldErrors>({});
const customErrors = ref<FieldErrors>({});
const notificationTargetErrors = ref<FieldErrors>({});
const notificationRuleErrors = ref<FieldErrors>({});
const notificationTargetForm = ref({
  id: null as number | null,
  label: '',
  service_url: '',
  enabled: true,
});
const notificationRuleForm = ref({
  id: null as number | null,
  enabled: true,
  delivery: 'push' as RuleDelivery,
  target_id: null as number | null,
  send_time: '21:00',
  timezone: '',
});

const isDark = computed(() => profile.value.theme === 'dark' || (profile.value.theme === 'system' && systemDark.value));
const isSaving = computed(() => savingAction.value !== null);
const todayValue = computed(() => today.value.totals.effective_volume_ml);
const todayTarget = computed(() => today.value.totals.target_ml || profile.value.daily_target_ml);
const todayPercent = computed(() => Math.min(999, Math.round((todayValue.value / Math.max(todayTarget.value, 1)) * 100)));
const activeEvents = computed(() => today.value.events.filter((event) => event.volume_ml > 0 && !event.undone_at).slice(0, 5));
const lastUndoable = computed(() => today.value.events.find((event) => event.volume_ml > 0 && !event.undone_at));
const volumeQuickActions = computed(() => quickActions.value.filter((item) => item.volume_ml));
const enabledContainers = computed(() => containers.value.filter((item) => item.is_enabled && item.capacity_ml));
const enabledNotificationTargets = computed(() => notificationTargets.value.filter((item) => item.enabled));
const pushConfigured = computed(() => Boolean(pushConfig.value?.enabled && pushConfig.value.public_key));
const pushCurrentEndpoint = computed(() => pushDeviceSubscription.value?.endpoint ?? null);
const pushCurrentBackendSubscription = computed(() => (
  pushCurrentEndpoint.value
    ? pushSubscriptions.value.find((item) => item.endpoint === pushCurrentEndpoint.value) ?? null
    : null
));
const pushDeviceIsSubscribed = computed(() => pushDeviceSubscription.value !== null);
const pushAccountSubscriptionCount = computed(() => pushSubscriptions.value.length);
const pushOtherDeviceCount = computed(() => Math.max(
  pushAccountSubscriptionCount.value - (pushCurrentBackendSubscription.value ? 1 : 0),
  0,
));
const pushPermissionLabel = computed(() => {
  if (pushPermission.value === 'unsupported') return 'Unsupported';
  return pushPermission.value.charAt(0).toUpperCase() + pushPermission.value.slice(1);
});
const pushDeviceLabel = computed(() => (pushDeviceIsSubscribed.value ? 'Subscribed' : 'Not subscribed'));
const pushAccountLabel = computed(() => {
  if (pushAccountSubscriptionCount.value === 0) return 'No devices';
  return pushAccountSubscriptionCount.value === 1 ? '1 device' : `${pushAccountSubscriptionCount.value} devices`;
});
const pushOtherDevicesLabel = computed(() => {
  if (pushOtherDeviceCount.value === 0) return 'No other devices';
  return pushOtherDeviceCount.value === 1 ? '1 other device' : `${pushOtherDeviceCount.value} other devices`;
});
const pushAccountNotice = computed(() => {
  if (!pushDeviceIsSubscribed.value && pushAccountSubscriptionCount.value > 0) {
    return 'Subscribed on another device.';
  }

  if (pushDeviceIsSubscribed.value && pushOtherDeviceCount.value > 0) {
    return `Also subscribed on ${pushOtherDevicesLabel.value.toLowerCase()}.`;
  }

  return '';
});
const activeTitle = computed(() => {
  switch (activeTab.value) {
    case 'history':
      return 'History';
    case 'stats':
      return 'Stats';
    case 'settings':
      return 'Settings';
    default:
      return 'Today';
  }
});
const historyRangeLabel = computed(() => `${historyRangeDays.value} days`);

const tabs: Array<{ id: Tab; label: string; icon: typeof Home }> = [
  { id: 'today', label: 'Today', icon: Home },
  { id: 'history', label: 'History', icon: History },
  { id: 'stats', label: 'Stats', icon: BarChart3 },
  { id: 'settings', label: 'Settings', icon: Settings },
];

function clearFieldErrors(target: { value: FieldErrors }) {
  target.value = {};
}

function setFieldError(target: { value: FieldErrors }, field: string, message: string) {
  target.value = {
    ...target.value,
    [field]: message,
  };
}

function showToast(tone: ToastTone, message: string, duration = 4000) {
  const id = nextToastId += 1;
  toasts.value = [...toasts.value, { id, tone, message }];

  const timerId = window.setTimeout(() => dismissToast(id), duration);
  toastTimers.set(id, timerId);
}

function dismissToast(id: number) {
  const timerId = toastTimers.get(id);
  if (timerId !== undefined) {
    window.clearTimeout(timerId);
    toastTimers.delete(id);
  }

  toasts.value = toasts.value.filter((toast) => toast.id !== id);
}

function errorMessage(caught: unknown, fallback = 'Something went wrong. Try again.'): string {
  const error = toApiError(caught);
  return error.message || fallback;
}

function errorDetail(caught: unknown): string {
  return toApiError(caught).detail.toLowerCase();
}

function isPending(action: string): boolean {
  return savingAction.value === action;
}

function validateProfileForm(): boolean {
  clearFieldErrors(profileErrors);

  const dailyTarget = Number(profile.value.daily_target_ml);
  if (!Number.isFinite(dailyTarget) || dailyTarget < 250 || dailyTarget > 10000) {
    setFieldError(profileErrors, 'daily_target_ml', 'Daily target must be between 250 and 10000 ml.');
  }

  if (!profile.value.timezone.trim()) {
    setFieldError(profileErrors, 'timezone', 'Timezone is required.');
  }

  return Object.keys(profileErrors.value).length === 0;
}

function validateNfcForm(): boolean {
  clearFieldErrors(nfcErrors);

  const needsCustomUrl = nfcForm.value.mode === 'custom_url_redirect' || nfcForm.value.action_type === 'custom_url';
  if (needsCustomUrl) {
    const customUrl = nfcForm.value.custom_url.trim();
    if (customUrl === '') {
      setFieldError(nfcErrors, 'custom_url', 'Custom URL is required.');
    } else {
      try {
        new URL(customUrl);
      } catch {
        setFieldError(nfcErrors, 'custom_url', 'Enter a valid absolute URL.');
      }
    }
  }

  if (nfcForm.value.mode === 'custom_url_redirect' && nfcForm.value.action_type !== 'custom_url') {
    setFieldError(nfcErrors, 'action_type', 'Use action "Custom URL" when mode is Custom URL.');
  }

  if (nfcForm.value.action_type === 'log_intake' && !nfcForm.value.quick_action_id) {
    const volume = Number(nfcForm.value.volume_ml);
    if (!Number.isFinite(volume) || volume < 1) {
      setFieldError(nfcErrors, 'volume_ml', 'Volume must be greater than zero.');
    }
  }

  return Object.keys(nfcErrors.value).length === 0;
}

function validateCustomForm(): boolean {
  clearFieldErrors(customErrors);

  const volume = Number(customVolume.value);
  if (!Number.isFinite(volume) || volume < 1) {
    setFieldError(customErrors, 'volume_ml', 'Volume must be greater than zero.');
  }

  return Object.keys(customErrors.value).length === 0;
}

function validateNotificationTargetForm(): boolean {
  clearFieldErrors(notificationTargetErrors);

  if (notificationTargetForm.value.label.trim() === '') {
    setFieldError(notificationTargetErrors, 'label', 'Target name is required.');
  }

  if (notificationTargetForm.value.service_url.trim() === '') {
    setFieldError(notificationTargetErrors, 'service_url', 'Target URL is required.');
  } else if (pregMatch(notificationTargetForm.value.service_url.trim(), '^[A-Za-z][A-Za-z0-9+.-]*://') === false) {
    setFieldError(notificationTargetErrors, 'service_url', 'Enter a valid Apprise target URL with scheme.');
  }

  return Object.keys(notificationTargetErrors.value).length === 0;
}

function validateNotificationRuleForm(): boolean {
  clearFieldErrors(notificationRuleErrors);

  if (pregMatch(notificationRuleForm.value.send_time.trim(), '^(2[0-3]|[01]\\d):([0-5]\\d)(:([0-5]\\d))?$') === false) {
    setFieldError(notificationRuleErrors, 'send_time', 'Send time must be HH:MM or HH:MM:SS.');
  }

  if (notificationRuleForm.value.delivery === 'apprise' && !notificationRuleForm.value.target_id) {
    setFieldError(notificationRuleErrors, 'target_id', 'Choose an enabled Apprise target.');
  }

  return Object.keys(notificationRuleErrors.value).length === 0;
}

function applyProfileApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('daily_target_ml')) {
    setFieldError(profileErrors, 'daily_target_ml', 'Daily target must be between 250 and 10000 ml.');
    return true;
  }

  if (detail.includes('timezone')) {
    setFieldError(profileErrors, 'timezone', 'Enter a valid timezone, for example Europe/Rome.');
    return true;
  }

  if (detail.includes('preferred_unit')) {
    setFieldError(profileErrors, 'preferred_unit', 'Choose ml or oz.');
    return true;
  }

  if (detail.includes('theme')) {
    setFieldError(profileErrors, 'theme', 'Choose system, light, or dark.');
    return true;
  }

  return false;
}

function applyNfcApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('custom_url')) {
    setFieldError(nfcErrors, 'custom_url', 'Enter a valid absolute URL.');
    return true;
  }

  if (detail.includes('action_type')) {
    setFieldError(nfcErrors, 'action_type', 'Use action "Custom URL" when mode is Custom URL.');
    return true;
  }

  if (detail.includes('volume_ml')) {
    setFieldError(nfcErrors, 'volume_ml', 'Volume must be greater than zero.');
    return true;
  }

  return false;
}

function applyCustomApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('volume_ml')) {
    setFieldError(customErrors, 'volume_ml', 'Volume must be greater than zero.');
    return true;
  }

  return false;
}

function applyNotificationTargetApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('label')) {
    setFieldError(notificationTargetErrors, 'label', 'Target name is required.');
    return true;
  }

  if (detail.includes('service_url')) {
    setFieldError(notificationTargetErrors, 'service_url', 'Enter a valid Apprise target URL with scheme.');
    return true;
  }

  return false;
}

function applyNotificationRuleApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('send_time')) {
    setFieldError(notificationRuleErrors, 'send_time', 'Send time must be HH:MM or HH:MM:SS.');
    return true;
  }

  if (detail.includes('timezone')) {
    setFieldError(notificationRuleErrors, 'timezone', 'Enter a valid IANA timezone or leave blank.');
    return true;
  }

  if (detail.includes('target_id')) {
    setFieldError(notificationRuleErrors, 'target_id', 'Choose an enabled Apprise target.');
    return true;
  }

  if (detail.includes('daily_summary')) {
    setFieldError(notificationRuleErrors, 'type', 'Only daily summary is supported currently.');
    return true;
  }

  return false;
}

function resetNotificationTargetForm() {
  notificationTargetForm.value = {
    id: null,
    label: '',
    service_url: '',
    enabled: true,
  };
  clearFieldErrors(notificationTargetErrors);
}

function resetNotificationRuleForm() {
  notificationRuleForm.value = {
    id: null,
    enabled: true,
    delivery: 'push',
    target_id: null,
    send_time: '21:00',
    timezone: '',
  };
  clearFieldErrors(notificationRuleErrors);
}

function editNotificationTarget(target: NotificationTarget) {
  notificationTargetForm.value = {
    id: target.id,
    label: target.label,
    service_url: target.service_url,
    enabled: target.enabled,
  };
  clearFieldErrors(notificationTargetErrors);
}

function editNotificationRule(rule: NotificationRule) {
  notificationRuleForm.value = {
    id: rule.id,
    enabled: rule.enabled,
    delivery: rule.target_id === null ? 'push' : 'apprise',
    target_id: rule.target_id,
    send_time: rule.send_time,
    timezone: rule.timezone ?? '',
  };
  clearFieldErrors(notificationRuleErrors);
}

function ruleDeliveryLabel(rule: NotificationRule) {
  if (rule.target_id === null) {
    return 'Browser Push';
  }

  return notificationTargets.value.find((item) => item.id === rule.target_id)?.label ?? 'Apprise target';
}

function formatSentAt(value: string | null | undefined) {
  if (!value) {
    return 'Never';
  }

  const date = new Date(value.endsWith('Z') ? value : `${value}Z`);
  return date.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
}

function pregMatch(value: string, pattern: string): boolean {
  return new RegExp(pattern).test(value);
}

function demoStats(): StatsPayload {
  const now = new Date();
  const days = Array.from({ length: 7 }, (_, index) => {
    const date = new Date(now);
    date.setDate(now.getDate() - (6 - index));
    const intake = [1400, 1900, 2200, 1600, 2400, 1750, 900][index];
    return {
      date: date.toISOString().slice(0, 10),
      target_ml: 2000,
      volume_ml: intake,
      effective_volume_ml: intake,
      percent: Math.round((intake / 2000) * 100),
      event_count: 4,
    };
  });

  return {
    profile: profile.value,
    range: { start_date: days[0].date, end_date: days[6].date, timezone: 'UTC' },
    totals: { volume_ml: days[6].volume_ml, effective_volume_ml: days[6].effective_volume_ml, target_ml: 2000, percent: days[6].percent },
    days,
    events: [
      { id: 3, event_time: new Date().toISOString(), volume_ml: 250, effective_volume_ml: 250, drink_type_id: 1, drink_type_name: 'Water', hydration_factor: 1, source: 'manual', quick_action_label: 'Glass' },
      { id: 2, event_time: new Date(Date.now() - 3600_000).toISOString(), volume_ml: 500, effective_volume_ml: 500, drink_type_id: 1, drink_type_name: 'Water', hydration_factor: 1, source: 'nfc', quick_action_label: 'Bottle' },
      { id: 1, event_time: new Date(Date.now() - 7200_000).toISOString(), volume_ml: 100, effective_volume_ml: 100, drink_type_id: 1, drink_type_name: 'Water', hydration_factor: 1, source: 'quick_action', quick_action_label: 'Sip' },
    ],
  };
}

function isoDate(value: Date): string {
  return value.toISOString().slice(0, 10);
}

function historyQuery(days: number): { start: string; end: string } {
  const end = new Date();
  end.setHours(0, 0, 0, 0);

  const start = new Date(end);
  start.setDate(start.getDate() - Math.max(days - 1, 0));

  return {
    start: isoDate(start),
    end: isoDate(end),
  };
}

function updatePushSupportState() {
  pushSupported.value = window.isSecureContext
    && 'Notification' in window
    && 'serviceWorker' in navigator
    && 'PushManager' in window;
  pushPermission.value = 'Notification' in window ? Notification.permission : 'unsupported';
}

function serviceWorkerPath() {
  return '/service-worker.js';
}

function serviceWorkerScope() {
  return import.meta.env.PROD ? '/app/' : '/';
}

function vapidKeyToArrayBuffer(key: string): ArrayBuffer {
  const padding = '='.repeat((4 - (key.length % 4)) % 4);
  const base64 = (key + padding).replace(/-/g, '+').replace(/_/g, '/');
  const raw = window.atob(base64);
  const buffer = new ArrayBuffer(raw.length);
  const output = new Uint8Array(buffer);

  for (let index = 0; index < raw.length; index += 1) {
    output[index] = raw.charCodeAt(index);
  }

  return buffer;
}

async function registerPushServiceWorker() {
  if (!pushSupported.value) {
    throw new Error('Browser does not support push notifications.');
  }

  let registration: ServiceWorkerRegistration;

  try {
    registration = await navigator.serviceWorker.register(serviceWorkerPath(), {
      scope: serviceWorkerScope(),
    });
    await navigator.serviceWorker.ready;
  } catch {
    throw new Error('Service worker not available.');
  }

  return registration;
}

async function currentPushRegistration(options: { ensure?: boolean } = {}): Promise<ServiceWorkerRegistration | null> {
  if (!('serviceWorker' in navigator)) {
    return null;
  }

  const existing = await navigator.serviceWorker.getRegistration(serviceWorkerScope())
    ?? await navigator.serviceWorker.getRegistration();
  if (existing !== undefined && existing !== null) {
    return existing;
  }

  if (!options.ensure) {
    return null;
  }

  try {
    return await registerPushServiceWorker();
  } catch {
    return null;
  }
}

async function syncCurrentDeviceSubscription(options: { ensureWorker?: boolean } = {}): Promise<PushSubscription | null> {
  updatePushSupportState();

  if (!pushSupported.value) {
    pushDeviceSubscription.value = null;
    return null;
  }

  const registration = await currentPushRegistration({ ensure: options.ensureWorker });
  const browserSubscription = registration ? await registration.pushManager.getSubscription() : null;
  pushDeviceSubscription.value = browserSubscription;

  return browserSubscription;
}

async function loadPushState() {
  updatePushSupportState();
  pushLoading.value = true;
  pushError.value = '';
  pushNotice.value = '';

  try {
    await syncCurrentDeviceSubscription();

    const [configData, subscriptionsData] = await Promise.all([
      api.pushConfig(),
      api.pushSubscriptions(),
    ]);
    pushConfig.value = configData;
    pushSubscriptions.value = subscriptionsData.items;
  } catch (caught) {
    pushConfig.value = null;
    pushSubscriptions.value = [];
    pushError.value = errorMessage(caught, 'Push status unavailable.');
  } finally {
    pushLoading.value = false;
  }
}

async function loadNotificationSettings() {
  notificationSettingsLoading.value = true;
  notificationSettingsError.value = '';

  try {
    const [targetsData, rulesData] = await Promise.all([
      api.notificationTargets(),
      api.notificationRules(),
    ]);
    notificationTargets.value = targetsData.items;
    notificationRules.value = rulesData.items;
  } catch (caught) {
    notificationTargets.value = [];
    notificationRules.value = [];
    notificationSettingsError.value = errorMessage(caught, 'Notification settings unavailable.');
  } finally {
    notificationSettingsLoading.value = false;
  }
}

async function loadAll() {
  loading.value = true;
  error.value = '';

  try {
    const [me, todayData, historyData, weeklyData, actions, drinks, containerData, tags] = await Promise.all([
      api.me(),
      api.today(),
      api.history(historyQuery(historyRangeDays.value)),
      api.weekly(),
      api.quickActions(),
      api.drinkTypes(),
      api.containers(),
      api.nfcTags(),
    ]);
    profile.value = me.profile;
    today.value = todayData;
    history.value = historyData;
    weekly.value = weeklyData;
    quickActions.value = actions.items.length ? actions.items : quickActions.value;
    drinkTypes.value = drinks.items.length ? drinks.items : drinkTypes.value;
    containers.value = containerData.items;
    nfcTags.value = tags.items;
    customDrinkTypeId.value = drinkTypes.value[0]?.id ?? null;
  } catch (caught) {
    error.value = errorMessage(caught);
  } finally {
    loading.value = false;
  }
}

async function loadHistory(days = historyRangeDays.value) {
  historyLoading.value = true;

  try {
    historyRangeDays.value = days;
    history.value = await api.history(historyQuery(days));
  } finally {
    historyLoading.value = false;
  }
}

async function refreshStats() {
  const [todayData, historyData, weeklyData] = await Promise.all([
    api.today(),
    api.history(historyQuery(historyRangeDays.value)),
    api.weekly(),
  ]);
  today.value = todayData;
  history.value = historyData;
  weekly.value = weeklyData;
}

async function logAction(action: QuickAction) {
  if (!action.volume_ml) {
    customOpen.value = true;
    customDrinkTypeId.value = action.drink_type_id ?? drinkTypes.value[0]?.id ?? null;
    return;
  }

  await runMutation('log-action', async () => {
    await api.logIntake({ quick_action_id: action.id });
    await refreshStats();
  }, {
    successMessage: `${action.label} logged.`,
  });
}

async function logCustom() {
  if (!validateCustomForm()) {
    return;
  }

  const success = await runMutation('log-custom', async () => {
    await api.logIntake({
      volume_ml: customVolume.value,
      drink_type_id: customDrinkTypeId.value,
      container_id: customContainerId.value,
      note: customNote.value || null,
    });
    await refreshStats();
  }, {
    successMessage: `${customVolume.value} ml logged.`,
    onError: applyCustomApiValidation,
  });

  if (success) {
    customOpen.value = false;
    customNote.value = '';
    clearFieldErrors(customErrors);
  }
}

async function undoLast() {
  if (!lastUndoable.value) return;

  await runMutation('undo-last', async () => {
    await api.undo(lastUndoable.value!.id);
    await refreshStats();
  }, {
    successMessage: 'Last event undone.',
  });
}

async function saveProfile() {
  if (!validateProfileForm()) {
    return;
  }

  await runMutation('save-profile', async () => {
    const response = await api.updateMe({
      display_name: profile.value.display_name,
      timezone: profile.value.timezone,
      daily_target_ml: Number(profile.value.daily_target_ml),
      preferred_unit: profile.value.preferred_unit,
      theme: profile.value.theme,
    });
    profile.value = response.profile;
    await refreshStats();
  }, {
    successMessage: 'Profile saved.',
    onError: applyProfileApiValidation,
  });
}

async function createNfcTag() {
  if (!validateNfcForm()) {
    return;
  }

  const success = await runMutation('create-nfc-tag', async () => {
    const payload = {
      ...nfcForm.value,
      quick_action_id: nfcForm.value.quick_action_id || null,
      volume_ml: nfcForm.value.quick_action_id ? null : nfcForm.value.volume_ml,
      custom_url: nfcForm.value.mode === 'custom_url_redirect' || nfcForm.value.action_type === 'custom_url'
        ? nfcForm.value.custom_url
        : null,
    };
    const response = await api.createNfcTag(payload);
    createdNfcUrl.value = response.item.short_url || '';
    nfcTags.value = (await api.nfcTags()).items;
  }, {
    successMessage: 'NFC tag created.',
    onError: applyNfcApiValidation,
  });

  if (success) {
    clearFieldErrors(nfcErrors);
  }
}

async function subscribeToPush() {
  pushLoading.value = true;
  pushError.value = '';
  pushNotice.value = '';

  try {
    updatePushSupportState();

    if (!pushSupported.value) {
      throw new Error('Push notifications are not supported in this browser or context.');
    }

    if (pushConfig.value === null) {
      await loadPushState();
    }

    if (!pushConfigured.value || !pushConfig.value) {
      throw new Error('Push notifications are not configured on server. Missing VAPID config.');
    }

    if (pushPermission.value === 'denied') {
      throw new Error('Notification permission denied. Enable notifications in browser settings and try again.');
    }

    if (pushPermission.value !== 'granted') {
      const permission = await Notification.requestPermission();
      pushPermission.value = permission;

      if (permission === 'denied') {
        throw new Error('Notification permission denied. Enable notifications in browser settings and try again.');
      }

      if (permission !== 'granted') {
        throw new Error('Notification permission was not granted.');
      }
    }

    const registration = await registerPushServiceWorker();
    let browserSubscription = await registration.pushManager.getSubscription();

    if (browserSubscription === null) {
      browserSubscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: vapidKeyToArrayBuffer(pushConfig.value.public_key),
      });
    }

    const payload = browserSubscription.toJSON() as Record<string, unknown>;
    if (!payload.endpoint) {
      throw new Error('Browser returned invalid push subscription payload.');
    }

    await api.createPushSubscription(payload);
    pushDeviceSubscription.value = browserSubscription;
    await loadPushState();
    pushNotice.value = 'Push notifications enabled.';
    showToast('success', pushNotice.value);
  } catch (caught) {
    pushError.value = errorMessage(caught, 'Push subscription failed.');
    showToast('error', pushError.value);
  } finally {
    pushLoading.value = false;
  }
}

async function unsubscribeFromPush() {
  pushLoading.value = true;
  pushError.value = '';
  pushNotice.value = '';

  try {
    updatePushSupportState();

    if (!pushSupported.value) {
      throw new Error('Push notifications are not supported in this browser or context.');
    }

    const browserSubscription = pushDeviceSubscription.value ?? await syncCurrentDeviceSubscription();
    const endpoint = browserSubscription?.endpoint ?? null;
    const backendSubscription = endpoint
      ? pushSubscriptions.value.find((item) => item.endpoint === endpoint) ?? null
      : null;

    if (browserSubscription === null && backendSubscription === null) {
      throw new Error('No current device push subscription found to remove.');
    }

    if (browserSubscription !== null) {
      await browserSubscription.unsubscribe();
    }

    if (backendSubscription !== null) {
      await api.deletePushSubscription(backendSubscription.id);
    }

    pushDeviceSubscription.value = null;
    await loadPushState();
    pushNotice.value = 'Push notifications disabled on this device.';
    showToast('success', pushNotice.value);
  } catch (caught) {
    pushError.value = errorMessage(caught, 'Push unsubscribe failed.');
    showToast('error', pushError.value);
  } finally {
    pushLoading.value = false;
  }
}

async function removeAllPushSubscriptions() {
  pushLoading.value = true;
  pushError.value = '';
  pushNotice.value = '';

  try {
    if (!window.confirm('Remove all push subscriptions from all devices?')) {
      return;
    }

    updatePushSupportState();

    if (pushSupported.value) {
      const browserSubscription = pushDeviceSubscription.value ?? await syncCurrentDeviceSubscription();
      if (browserSubscription !== null) {
        await browserSubscription.unsubscribe();
      }
    }

    await api.deleteAllPushSubscriptions();
    pushDeviceSubscription.value = null;
    await loadPushState();
    pushNotice.value = 'All push subscriptions removed.';
    showToast('success', pushNotice.value);
  } catch (caught) {
    pushError.value = errorMessage(caught, 'Push cleanup failed.');
    showToast('error', pushError.value);
  } finally {
    pushLoading.value = false;
  }
}

function notificationRulePayload() {
  return {
    type: 'daily_summary',
    enabled: notificationRuleForm.value.enabled,
    send_time: notificationRuleForm.value.send_time.trim(),
    timezone: notificationRuleForm.value.timezone.trim() || null,
    target_id: notificationRuleForm.value.delivery === 'apprise'
      ? notificationRuleForm.value.target_id
      : null,
  };
}

async function saveNotificationTarget() {
  if (!validateNotificationTargetForm()) {
    return;
  }

  const editingId = notificationTargetForm.value.id;
  const success = await runMutation(editingId ? 'update-notification-target' : 'create-notification-target', async () => {
    const payload = {
      label: notificationTargetForm.value.label.trim(),
      service_url: notificationTargetForm.value.service_url.trim(),
      enabled: notificationTargetForm.value.enabled,
      type: 'apprise',
    };

    if (editingId) {
      await api.updateNotificationTarget(editingId, payload);
    } else {
      await api.createNotificationTarget(payload);
    }

    await loadNotificationSettings();
  }, {
    successMessage: editingId ? 'Apprise target saved.' : 'Apprise target created.',
    onError: applyNotificationTargetApiValidation,
  });

  if (success) {
    resetNotificationTargetForm();
  }
}

async function deleteNotificationTarget(target: NotificationTarget) {
  if (!window.confirm(`Delete Apprise target "${target.label}"?`)) {
    return;
  }

  const success = await runMutation('delete-notification-target', async () => {
    await api.deleteNotificationTarget(target.id);
    await loadNotificationSettings();
  }, {
    successMessage: 'Apprise target deleted.',
  });

  if (success && notificationTargetForm.value.id === target.id) {
    resetNotificationTargetForm();
  }
}

async function saveNotificationRule() {
  if (!validateNotificationRuleForm()) {
    return;
  }

  const editingId = notificationRuleForm.value.id;
  const success = await runMutation(editingId ? 'update-notification-rule' : 'create-notification-rule', async () => {
    const payload = notificationRulePayload();

    if (editingId) {
      await api.updateNotificationRule(editingId, payload);
    } else {
      await api.createNotificationRule(payload);
    }

    await loadNotificationSettings();
  }, {
    successMessage: editingId ? 'Daily summary rule saved.' : 'Daily summary rule created.',
    onError: applyNotificationRuleApiValidation,
  });

  if (success) {
    resetNotificationRuleForm();
  }
}

async function deleteNotificationRule(rule: NotificationRule) {
  if (!window.confirm('Delete this daily summary rule?')) {
    return;
  }

  const success = await runMutation('delete-notification-rule', async () => {
    await api.deleteNotificationRule(rule.id);
    await loadNotificationSettings();
  }, {
    successMessage: 'Daily summary rule deleted.',
  });

  if (success && notificationRuleForm.value.id === rule.id) {
    resetNotificationRuleForm();
  }
}

async function runMutation(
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

function formatVolume(value: number) {
  if (profile.value.preferred_unit === 'oz') {
    return `${Math.round(value / 29.5735)} oz`;
  }

  return `${value.toLocaleString()} ml`;
}

function formatTime(event: IntakeEvent) {
  const date = new Date(event.event_time.endsWith('Z') ? event.event_time : `${event.event_time}Z`);
  return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

function quickIcon(action: QuickAction) {
  if (action.label.toLowerCase().includes('glass')) return CupSoda;
  if (action.label.toLowerCase().includes('bottle')) return Milk;
  if (action.label.toLowerCase().includes('custom')) return Plus;
  return Droplet;
}

onMounted(() => {
  systemDark.value = window.matchMedia('(prefers-color-scheme: dark)').matches;
  updatePushSupportState();
  loadAll();
  loadPushState();
  loadNotificationSettings();
});

onBeforeUnmount(() => {
  toastTimers.forEach((timerId) => window.clearTimeout(timerId));
  toastTimers.clear();
});
</script>

<template>
  <div :class="{ dark: isDark }" class="bg-slate-50 text-ink transition-colors dark:bg-slate-950 dark:text-slate-50">
    <ToastStack :toasts="toasts" @dismiss="dismissToast" />

    <div class="mx-auto flex min-h-[100dvh] w-full max-w-[640px] flex-col">
      <main class="flex-1 overflow-y-auto overscroll-contain px-4 pb-6 pt-5">
        <header class="mb-5 flex items-center justify-between">
          <div>
            <p class="text-sm font-semibold uppercase tracking-normal text-water">ISMENOS</p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-normal">{{ activeTitle }}</h1>
          </div>
          <div class="flex items-center gap-2">
            <button
              class="tap grid place-items-center rounded-lg border border-slate-200 bg-white text-slate-700 shadow-calm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200"
              type="button"
              :title="isDark ? 'Dark' : 'Light'"
              @click="profile.theme = isDark ? 'light' : 'dark'"
            >
              <Moon v-if="isDark" class="h-5 w-5" />
              <Sun v-else class="h-5 w-5" />
            </button>
            <button
              class="tap grid place-items-center rounded-lg border border-slate-200 bg-white text-slate-700 shadow-calm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200"
              type="button"
              title="Profile"
              @click="activeTab = 'settings'"
            >
              <UserRound class="h-5 w-5" />
            </button>
          </div>
        </header>

        <div v-if="error" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
          {{ error }}
        </div>

        <section v-show="activeTab === 'today'" class="space-y-5">
          <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <ProgressRing :value="todayValue" :target="todayTarget" :percent="todayPercent" />
            <button
              class="tap mt-3 flex w-full items-center justify-center gap-2 rounded-lg bg-ink px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 dark:bg-water"
              type="button"
              :disabled="!lastUndoable || isSaving"
              @click="undoLast"
            >
              <Undo2 class="h-5 w-5" />
              {{ isPending('undo-last') ? 'Undoing…' : 'Undo last event' }}
            </button>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <button
              v-for="action in quickActions"
              :key="action.id"
              type="button"
              class="tap rounded-lg border border-slate-200 bg-white p-4 text-left shadow-calm transition active:scale-[0.99] dark:border-slate-800 dark:bg-slate-900"
              :disabled="isSaving"
              @click="logAction(action)"
            >
              <component :is="quickIcon(action)" class="mb-4 h-7 w-7" :style="{ color: action.color }" />
              <span class="block text-lg font-extrabold">{{ action.label }}</span>
              <span class="mt-1 block text-sm font-medium text-slate-500 dark:text-slate-400">{{ action.volume_ml ? formatVolume(action.volume_ml) : 'Custom' }}</span>
            </button>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex items-center justify-between">
              <h2 class="text-lg font-extrabold">History</h2>
              <button class="tap grid place-items-center rounded-lg text-water" type="button" title="History" @click="activeTab = 'history'">
                <ChevronRight class="h-5 w-5" />
              </button>
            </div>
            <div class="space-y-2">
              <div v-for="event in activeEvents" :key="event.id" class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div>
                  <p class="font-bold">{{ event.quick_action_label || event.drink_type_name || 'Water' }}</p>
                  <p class="text-sm text-slate-500 dark:text-slate-400">{{ formatTime(event) }} · {{ event.source }}</p>
                </div>
                <span class="font-extrabold text-water">{{ formatVolume(event.volume_ml) }}</span>
              </div>
              <div v-if="!activeEvents.length" class="rounded-lg bg-slate-50 px-3 py-8 text-center font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No events yet
              </div>
            </div>
          </div>
        </section>

        <section v-show="activeTab === 'history'" class="space-y-4">
          <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white p-3 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <div>
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Range</p>
              <p class="text-base font-extrabold">{{ historyRangeLabel }}</p>
            </div>
            <div class="flex gap-2">
              <button
                v-for="days in HISTORY_RANGE_OPTIONS"
                :key="days"
                type="button"
                class="tap rounded-lg px-3 py-2 text-sm font-bold"
                :class="historyRangeDays === days ? 'bg-water text-white' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'"
                :disabled="historyLoading"
                @click="loadHistory(days)"
              >
                {{ days }}d
              </button>
            </div>
          </div>
          <div class="flex gap-3">
            <a class="tap flex flex-1 items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white" href="/api/export.csv">
              <Download class="h-5 w-5" />
              CSV
            </a>
            <a class="tap flex flex-1 items-center justify-center gap-2 rounded-lg bg-ink px-4 font-bold text-white dark:bg-slate-800" href="/api/export.json">
              <Download class="h-5 w-5" />
              JSON
            </a>
          </div>
          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-lg font-extrabold">Daily</h2>
            <div class="space-y-2">
              <div v-for="day in history.days.slice().reverse()" :key="day.date" class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800">
                <div class="mb-2 flex items-center justify-between">
                  <span class="font-bold">{{ new Date(day.date + 'T00:00:00').toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' }) }}</span>
                  <span class="font-extrabold text-water">{{ formatVolume(day.effective_volume_ml) }}</span>
                </div>
                <div class="h-2 overflow-hidden rounded bg-slate-200 dark:bg-slate-700">
                  <div class="h-full rounded bg-water" :style="{ width: `${Math.min(day.percent, 100)}%` }"></div>
                </div>
              </div>
              <div v-if="historyLoading" class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                Loading history…
              </div>
            </div>
          </div>
        </section>

        <section v-show="activeTab === 'stats'" class="space-y-4">
          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 text-lg font-extrabold">Weekly</h2>
            <WeeklyChart :days="weekly.days" :dark="isDark" />
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Average</p>
              <p class="mt-2 text-2xl font-extrabold">{{ formatVolume(Math.round(weekly.totals.effective_volume_ml / Math.max(weekly.days.length, 1))) }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Completion</p>
              <p class="mt-2 text-2xl font-extrabold">{{ weekly.totals.percent }}%</p>
            </div>
          </div>
        </section>

        <section v-show="activeTab === 'settings'" class="space-y-4">
          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-4 text-lg font-extrabold">Profile</h2>
            <form class="space-y-3" @submit.prevent="saveProfile">
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
                <input v-model="profile.display_name" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" type="text">
              </label>
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Daily target</span>
                <input
                  v-model.number="profile.daily_target_ml"
                  :aria-invalid="profileErrors.daily_target_ml ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="profileErrors.daily_target_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  type="number"
                  min="250"
                  step="50"
                >
                <p v-if="profileErrors.daily_target_ml" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ profileErrors.daily_target_ml }}</p>
              </label>
              <div class="grid grid-cols-2 gap-3">
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Unit</span>
                  <select
                    v-model="profile.preferred_unit"
                    :aria-invalid="profileErrors.preferred_unit ? 'true' : 'false'"
                    :disabled="isSaving"
                    class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                    :class="profileErrors.preferred_unit ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  >
                    <option value="ml">ml</option>
                    <option value="oz">oz</option>
                  </select>
                  <p v-if="profileErrors.preferred_unit" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ profileErrors.preferred_unit }}</p>
                </label>
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Theme</span>
                  <select
                    v-model="profile.theme"
                    :aria-invalid="profileErrors.theme ? 'true' : 'false'"
                    :disabled="isSaving"
                    class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                    :class="profileErrors.theme ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  >
                    <option value="system">System</option>
                    <option value="light">Light</option>
                    <option value="dark">Dark</option>
                  </select>
                  <p v-if="profileErrors.theme" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ profileErrors.theme }}</p>
                </label>
              </div>
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Timezone</span>
                <input
                  v-model="profile.timezone"
                  :aria-invalid="profileErrors.timezone ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="profileErrors.timezone ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  type="text"
                >
                <p v-if="profileErrors.timezone" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ profileErrors.timezone }}</p>
              </label>
              <button class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">
                <Save class="h-5 w-5" />
                {{ isPending('save-profile') ? 'Saving…' : 'Save' }}
              </button>
              <a class="tap flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 font-bold dark:border-slate-700" href="/logout">
                Log out
              </a>
            </form>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-4 flex items-center gap-2 text-lg font-extrabold"><Bell class="h-5 w-5 text-water" /> Notifications</h2>
            <div class="space-y-3">
              <div v-if="pushError" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
                {{ pushError }}
              </div>
              <div v-if="pushNotice" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100" role="status">
                {{ pushNotice }}
              </div>
              <div class="space-y-2 text-sm">
                <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <p class="font-semibold text-slate-500 dark:text-slate-400">Permission</p>
                  <p class="font-bold">{{ pushPermissionLabel }}</p>
                </div>
                <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <p class="font-semibold text-slate-500 dark:text-slate-400">This device</p>
                  <p class="font-bold">{{ pushDeviceLabel }}</p>
                </div>
                <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <p class="font-semibold text-slate-500 dark:text-slate-400">Account subscriptions</p>
                  <p class="font-bold">{{ pushAccountLabel }}</p>
                </div>
              </div>
              <p v-if="pushAccountNotice" class="text-sm font-medium text-slate-500 dark:text-slate-400">
                {{ pushAccountNotice }}
              </p>
              <p v-if="pushConfig && !pushConfigured" class="text-sm font-medium text-slate-500 dark:text-slate-400">
                Server push config missing or disabled. Subscribe will fail until VAPID config is set.
              </p>
              <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <button v-if="!pushDeviceIsSubscribed" class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="button" :disabled="pushLoading" @click="subscribeToPush">
                  <Bell class="h-5 w-5" />
                  {{ pushLoading ? 'Working…' : 'Subscribe this device' }}
                </button>
                <button v-if="pushDeviceIsSubscribed" class="tap flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 font-bold dark:border-slate-700" type="button" :disabled="pushLoading" @click="unsubscribeFromPush">
                  <Undo2 class="h-5 w-5" />
                  Unsubscribe this device
                </button>
              </div>
              <button
                v-if="pushAccountSubscriptionCount > 0"
                class="tap flex w-full items-center justify-center gap-2 rounded-lg border border-rose-300 px-4 font-bold text-rose-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-rose-800 dark:text-rose-300"
                type="button"
                :disabled="pushLoading"
                @click="removeAllPushSubscriptions"
              >
                <Undo2 class="h-5 w-5" />
                Remove all devices
              </button>
              <p class="text-sm font-medium text-slate-500 dark:text-slate-400">
                Permission is requested only after you click Subscribe this device.
              </p>
            </div>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-lg font-extrabold">Notification Management</h2>
            <div class="mt-3 space-y-2 text-sm text-slate-600 dark:text-slate-300">
              <p>Only daily summary is supported currently.</p>
              <p>Browser Push delivery requires an active device subscription in this browser.</p>
              <p>Apprise delivery requires <code>NOTIFICATIONS_ENABLED=true</code> and a valid target URL.</p>
            </div>
            <div v-if="notificationSettingsError" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
              {{ notificationSettingsError }}
            </div>
            <div v-if="notificationSettingsLoading" class="mt-3 rounded-lg bg-slate-50 px-3 py-4 text-center text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
              Loading notification settings…
            </div>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex items-center justify-between gap-3">
              <h2 class="text-lg font-extrabold">Apprise Targets</h2>
              <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetNotificationTargetForm">New target</button>
            </div>
            <form class="space-y-3" @submit.prevent="saveNotificationTarget">
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
                <input
                  v-model="notificationTargetForm.label"
                  :aria-invalid="notificationTargetErrors.label ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="notificationTargetErrors.label ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  type="text"
                >
                <p v-if="notificationTargetErrors.label" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ notificationTargetErrors.label }}</p>
              </label>
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Target URL</span>
                <input
                  v-model="notificationTargetForm.service_url"
                  :aria-invalid="notificationTargetErrors.service_url ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="notificationTargetErrors.service_url ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  type="text"
                  placeholder="mailto://alerts@example.test"
                >
                <p v-if="notificationTargetErrors.service_url" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ notificationTargetErrors.service_url }}</p>
              </label>
              <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <input v-model="notificationTargetForm.enabled" :disabled="isSaving" class="h-4 w-4" type="checkbox">
                Enabled
              </label>
              <div class="grid grid-cols-2 gap-3">
                <button class="tap flex items-center justify-center gap-2 rounded-lg bg-water px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">
                  <Save class="h-5 w-5" />
                  {{ isPending(notificationTargetForm.id ? 'update-notification-target' : 'create-notification-target') ? 'Saving…' : (notificationTargetForm.id ? 'Save target' : 'Create target') }}
                </button>
                <button class="tap rounded-lg border border-slate-300 px-4 py-3 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetNotificationTargetForm">Cancel</button>
              </div>
            </form>
            <div class="mt-4 space-y-2">
              <div v-if="notificationTargets.length === 0" class="rounded-lg bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No Apprise targets yet.
              </div>
              <div v-for="target in notificationTargets" :key="target.id" class="rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <p class="font-bold">{{ target.label }}</p>
                    <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ target.service_url }}</p>
                    <p class="mt-1 text-xs font-semibold" :class="target.enabled ? 'text-water' : 'text-slate-500 dark:text-slate-400'">{{ target.enabled ? 'Enabled' : 'Disabled' }}</p>
                  </div>
                  <div class="flex items-center gap-2">
                    <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="editNotificationTarget(target)">Edit</button>
                    <button class="tap flex items-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" type="button" :disabled="isSaving" @click="deleteNotificationTarget(target)">
                      <Trash2 class="h-4 w-4" />
                      Delete
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex items-center justify-between gap-3">
              <h2 class="text-lg font-extrabold">Daily Summary Rules</h2>
              <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetNotificationRuleForm">New rule</button>
            </div>
            <form class="space-y-3" @submit.prevent="saveNotificationRule">
              <div class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                Type: Daily summary
              </div>
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Delivery</span>
                <select v-model="notificationRuleForm.delivery" :disabled="isSaving" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950">
                  <option value="push">Browser Push</option>
                  <option value="apprise">Apprise target</option>
                </select>
              </label>
              <label v-if="notificationRuleForm.delivery === 'apprise'" class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Apprise target</span>
                <select
                  v-model="notificationRuleForm.target_id"
                  :aria-invalid="notificationRuleErrors.target_id ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="notificationRuleErrors.target_id ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                >
                  <option :value="null">Choose target</option>
                  <option v-for="target in enabledNotificationTargets" :key="target.id" :value="target.id">{{ target.label }}</option>
                </select>
                <p v-if="notificationRuleErrors.target_id" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ notificationRuleErrors.target_id }}</p>
                <p v-else-if="enabledNotificationTargets.length === 0" class="mt-1 text-sm font-medium text-slate-500 dark:text-slate-400">Create and enable an Apprise target first.</p>
              </label>
              <p v-else class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                Browser Push rules send only to subscribed devices on this account.
              </p>
              <div class="grid grid-cols-2 gap-3">
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Send time</span>
                  <input
                    v-model="notificationRuleForm.send_time"
                    :aria-invalid="notificationRuleErrors.send_time ? 'true' : 'false'"
                    :disabled="isSaving"
                    class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                    :class="notificationRuleErrors.send_time ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                    type="time"
                    step="1"
                  >
                  <p v-if="notificationRuleErrors.send_time" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ notificationRuleErrors.send_time }}</p>
                </label>
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Timezone</span>
                  <input
                    v-model="notificationRuleForm.timezone"
                    :aria-invalid="notificationRuleErrors.timezone ? 'true' : 'false'"
                    :disabled="isSaving"
                    class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                    :class="notificationRuleErrors.timezone ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                    type="text"
                    placeholder="Leave blank for profile timezone"
                  >
                  <p v-if="notificationRuleErrors.timezone" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ notificationRuleErrors.timezone }}</p>
                </label>
              </div>
              <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <input v-model="notificationRuleForm.enabled" :disabled="isSaving" class="h-4 w-4" type="checkbox">
                Enabled
              </label>
              <p v-if="notificationRuleErrors.type" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ notificationRuleErrors.type }}</p>
              <div class="grid grid-cols-2 gap-3">
                <button class="tap flex items-center justify-center gap-2 rounded-lg bg-water px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">
                  <Save class="h-5 w-5" />
                  {{ isPending(notificationRuleForm.id ? 'update-notification-rule' : 'create-notification-rule') ? 'Saving…' : (notificationRuleForm.id ? 'Save rule' : 'Create rule') }}
                </button>
                <button class="tap rounded-lg border border-slate-300 px-4 py-3 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetNotificationRuleForm">Cancel</button>
              </div>
            </form>
            <div class="mt-4 space-y-2">
              <div v-if="notificationRules.length === 0" class="rounded-lg bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No daily summary rules yet.
              </div>
              <div v-for="rule in notificationRules" :key="rule.id" class="rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div class="flex items-start justify-between gap-3">
                  <div>
                    <p class="font-bold">{{ ruleDeliveryLabel(rule) }}</p>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ rule.send_time }} · {{ rule.timezone || 'Profile timezone fallback' }}</p>
                    <p class="mt-1 text-xs font-semibold" :class="rule.enabled ? 'text-water' : 'text-slate-500 dark:text-slate-400'">{{ rule.enabled ? 'Enabled' : 'Disabled' }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Last sent: {{ formatSentAt(rule.last_sent_at) }}</p>
                  </div>
                  <div class="flex items-center gap-2">
                    <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="editNotificationRule(rule)">Edit</button>
                    <button class="tap flex items-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" type="button" :disabled="isSaving" @click="deleteNotificationRule(rule)">
                      <Trash2 class="h-4 w-4" />
                      Delete
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-4 flex items-center gap-2 text-lg font-extrabold"><Radio class="h-5 w-5 text-water" /> NFC</h2>
            <form class="space-y-3" @submit.prevent="createNfcTag">
              <input v-model="nfcForm.label" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" type="text" aria-label="NFC label">
              <div class="grid grid-cols-2 gap-3">
                <select v-model="nfcForm.mode" class="tap rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="NFC mode">
                  <option value="confirmation_page">Confirm</option>
                  <option value="silent_log">Silent</option>
                  <option value="dashboard_redirect">Dashboard</option>
                  <option value="custom_url_redirect">Custom URL</option>
                </select>
                <select
                  v-model="nfcForm.action_type"
                  :aria-invalid="nfcErrors.action_type ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="nfcErrors.action_type ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  aria-label="NFC action"
                >
                  <option value="log_intake">Log</option>
                  <option value="undo_last">Undo last</option>
                  <option value="custom_url">Custom URL</option>
                </select>
              </div>
              <p v-if="nfcErrors.action_type" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.action_type }}</p>
              <select v-model.number="nfcForm.quick_action_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Quick action">
                <option :value="null">Direct volume</option>
                <option v-for="action in volumeQuickActions" :key="action.id" :value="action.id">{{ action.label }} · {{ action.volume_ml }} ml</option>
              </select>
              <input
                v-if="!nfcForm.quick_action_id"
                v-model.number="nfcForm.volume_ml"
                :aria-invalid="nfcErrors.volume_ml ? 'true' : 'false'"
                :disabled="isSaving"
                class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                :class="nfcErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                type="number"
                min="1"
                aria-label="NFC volume"
              >
              <p v-if="nfcErrors.volume_ml" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.volume_ml }}</p>
              <input
                v-if="nfcForm.mode === 'custom_url_redirect' || nfcForm.action_type === 'custom_url'"
                v-model="nfcForm.custom_url"
                :aria-invalid="nfcErrors.custom_url ? 'true' : 'false'"
                :disabled="isSaving"
                class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                :class="nfcErrors.custom_url ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                type="url"
                aria-label="Custom URL"
              >
              <p v-if="nfcErrors.custom_url" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.custom_url }}</p>
              <button class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-ink px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 dark:bg-water" type="submit" :disabled="isSaving">
                <Plus class="h-5 w-5" />
                {{ isPending('create-nfc-tag') ? 'Creating…' : 'Create NFC tag' }}
              </button>
              <div v-if="createdNfcUrl" class="rounded-lg bg-slate-50 p-3 text-sm font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200" role="status">{{ createdNfcUrl }}</div>
              <div class="space-y-2">
                <div v-for="tag in nfcTags" :key="tag.id" class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <div>
                    <p class="font-bold">{{ tag.label }}</p>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ tag.mode }} · {{ tag.action_type }}</p>
                  </div>
                  <span class="text-sm font-bold" :class="tag.is_enabled ? 'text-mint' : 'text-slate-500'">{{ tag.is_enabled ? 'On' : 'Off' }}</span>
                </div>
              </div>
            </form>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-lg font-extrabold">Containers</h2>
            <div class="space-y-2">
              <div v-for="container in containers" :key="container.id" class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <span class="font-bold">{{ container.name }}</span>
                <span class="text-sm font-semibold" :class="container.is_enabled ? 'text-water' : 'text-slate-500'">{{ container.capacity_ml ? `${container.capacity_ml} ml` : 'No capacity' }}</span>
              </div>
            </div>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-lg font-extrabold">Drink types</h2>
            <div class="space-y-2">
              <div v-for="drink in drinkTypes" :key="drink.id" class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <span class="font-bold">{{ drink.name }}</span>
                <span class="text-sm font-semibold text-slate-500 dark:text-slate-400">×{{ drink.hydration_factor }}</span>
              </div>
            </div>
          </div>
        </section>
      </main>

      <nav class="sticky bottom-0 z-10 border-t border-slate-200 bg-white/95 px-3 pb-[calc(env(safe-area-inset-bottom)+10px)] pt-2 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95">
        <div class="grid grid-cols-4 gap-1">
          <button
            v-for="tab in tabs"
            :key="tab.id"
            type="button"
            class="tap flex flex-col items-center justify-center rounded-lg text-xs font-bold"
            :class="activeTab === tab.id ? 'bg-water text-white' : 'text-slate-500 dark:text-slate-400'"
            @click="activeTab = tab.id"
          >
            <component :is="tab.icon" class="mb-1 h-5 w-5" />
            {{ tab.label }}
          </button>
        </div>
      </nav>
    </div>

    <div v-if="customOpen" class="fixed inset-0 z-20 grid place-items-end bg-slate-950/50 p-3 sm:place-items-center">
      <div class="w-full max-w-[480px] rounded-lg bg-white p-4 shadow-calm dark:bg-slate-900">
        <h2 class="mb-4 text-lg font-extrabold">Custom</h2>
        <form class="space-y-3" @submit.prevent="logCustom">
          <input
            v-model.number="customVolume"
            :aria-invalid="customErrors.volume_ml ? 'true' : 'false'"
            :disabled="isSaving"
            class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
            :class="customErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
            type="number"
            min="1"
            step="25"
            aria-label="Custom volume"
          >
          <p v-if="customErrors.volume_ml" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ customErrors.volume_ml }}</p>
          <select v-model.number="customDrinkTypeId" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Drink type">
            <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
          </select>
          <select v-model.number="customContainerId" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Container">
            <option :value="null">No container</option>
            <option v-for="container in enabledContainers" :key="container.id" :value="container.id">{{ container.name }} · {{ container.capacity_ml }} ml</option>
          </select>
          <textarea v-model="customNote" class="min-h-24 w-full rounded-lg border border-slate-300 bg-white px-3 py-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Note"></textarea>
          <div class="grid grid-cols-2 gap-3">
            <button class="tap rounded-lg border border-slate-300 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="customOpen = false">Cancel</button>
            <button class="tap rounded-lg bg-water font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">{{ isPending('log-custom') ? 'Logging…' : 'Log' }}</button>
          </div>
        </form>
      </div>
    </div>

    <div v-if="loading" class="fixed inset-x-0 top-0 h-1 overflow-hidden bg-slate-200 dark:bg-slate-800">
      <div class="h-full w-1/2 animate-pulse bg-water"></div>
    </div>
  </div>
</template>
