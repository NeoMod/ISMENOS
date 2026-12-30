<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue';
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
import { api, ApiError, toApiError, type Container, type DrinkType, type IntakeEvent, type NfcTag, type NotificationRule, type NotificationTarget, type Profile, type PushConfig, type PushSubscriptionItem, type QuickAction, type StatsPayload } from './api';
import { containerIcon, drinkIcon } from './icons';
import ToastStack from './components/ToastStack.vue';
import ToggleSwitch from './components/ToggleSwitch.vue';

type Tab = 'today' | 'history' | 'stats' | 'settings';
type PushPermissionState = NotificationPermission | 'unsupported';
type RuleDelivery = 'push' | 'apprise';
type ToastTone = 'success' | 'error' | 'info';
type QuickActionInputMode = 'volume' | 'container';
type ToastItem = { id: number; tone: ToastTone; message: string };
type FieldErrors = Record<string, string>;
const DEFAULT_HISTORY_RANGE_DAYS = 7;
const HISTORY_RANGE_OPTIONS = [7, 14, 30];

const activeTab = ref<Tab>('today');
const loading = ref(true);
const historyLoading = ref(false);
const savingAction = ref<string | null>(null);
const error = ref('');
const systemDark = ref(window.matchMedia('(prefers-color-scheme: dark)').matches);
const toasts = ref<ToastItem[]>([]);
const toastTimers = new Map<number, number>();

let nextToastId = 0;

const profile = ref<Profile>({
  id: 1,
  display_name: '',
  timezone: 'UTC',
  daily_target_ml: 2000,
  preferred_unit: 'ml',
  theme: 'system',
});

const today = ref<StatsPayload>(emptyStats());
const history = ref<StatsPayload>(emptyStats());
const historyRangeDays = ref(DEFAULT_HISTORY_RANGE_DAYS);
const weekly = ref<StatsPayload>(emptyStats());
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
  drink_type_id: 1 as number | null,
  container_id: null as number | null,
  custom_url: '',
});
const createdNfcTag = ref<NfcTag | null>(null);
const NFC_MODES: Record<string, { label: string; hint: string }> = {
  confirmation_page: { label: 'Confirm', hint: 'Runs the action, then shows the result with a dashboard button.' },
  silent_log: { label: 'Silent', hint: 'Runs the action, shows the result for a moment, then opens the dashboard.' },
  dashboard_redirect: { label: 'Dashboard', hint: 'Runs the action, then opens the dashboard straight away.' },
  custom_url_redirect: { label: 'Custom URL', hint: 'Opens your URL. Logs nothing.' },
};
const NFC_ACTIONS: Record<string, string> = { log_intake: 'Log', undo_last: 'Undo last', custom_url: 'Custom URL' };
const profileErrors = ref<FieldErrors>({});
const nfcErrors = ref<FieldErrors>({});
const customErrors = ref<FieldErrors>({});
const quickActionErrors = ref<FieldErrors>({});
const containerErrors = ref<FieldErrors>({});
const drinkTypeErrors = ref<FieldErrors>({});
const notificationTargetErrors = ref<FieldErrors>({});
const notificationRuleErrors = ref<FieldErrors>({});
const nfcInputMode = ref<'volume' | 'container' | 'quick-action'>('volume');
const quickActionInputMode = ref<QuickActionInputMode>('volume');
const quickActionForm = ref({
  id: null as number | null,
  label: '',
  volume_ml: '250',
  drink_type_id: 1 as number | null,
  container_id: null as number | null,
  is_enabled: true,
});
const containerForm = ref({
  id: null as number | null,
  name: '',
  capacity_ml: '250',
  is_enabled: true,
});
const drinkTypeForm = ref({
  id: null as number | null,
  name: '',
  hydration_factor: '1.00',
  is_default: false,
});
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
const profileDetails = ref<HTMLDetailsElement | null>(null);
const pushDevicesDetails = ref<HTMLDetailsElement | null>(null);
const notificationDetails = ref<HTMLDetailsElement | null>(null);
const quickActionsDetails = ref<HTMLDetailsElement | null>(null);
const nfcDetails = ref<HTMLDetailsElement | null>(null);
const containersDetails = ref<HTMLDetailsElement | null>(null);
const drinkTypesDetails = ref<HTMLDetailsElement | null>(null);
const quickActionNameInput = ref<HTMLInputElement | null>(null);
const quickActionVolumeInput = ref<HTMLInputElement | null>(null);
const quickActionContainerInput = ref<HTMLSelectElement | null>(null);
const containerNameInput = ref<HTMLInputElement | null>(null);
const containerCapacityInput = ref<HTMLInputElement | null>(null);
const drinkTypeNameInput = ref<HTMLInputElement | null>(null);

const isDark = computed(() => profile.value.theme === 'dark' || (profile.value.theme === 'system' && systemDark.value));
const isSaving = computed(() => savingAction.value !== null);
const todayValue = computed(() => today.value.totals.effective_volume_ml);
const todayTarget = computed(() => today.value.totals.target_ml || profile.value.daily_target_ml);
const todayPercent = computed(() => Math.min(999, Math.round((todayValue.value / Math.max(todayTarget.value, 1)) * 100)));
const todayVisualPercent = computed(() => Math.min(Math.max(todayPercent.value, 0), 100));
const activeEvents = computed(() => today.value.events.filter((event) => event.volume_ml > 0 && !event.undone_at).slice(0, 5));
const lastUndoable = computed(() => today.value.events.find((event) => event.volume_ml > 0 && !event.undone_at));
const quickActionsSorted = computed(() => quickActions.value.slice().sort((left, right) => left.sort_order - right.sort_order || left.id - right.id));
const activeQuickActions = computed(() => quickActionsSorted.value.filter((item) => flagValue(item.is_enabled)));
const volumeQuickActions = computed(() => activeQuickActions.value.filter((item) => item.volume_ml || item.container_id));
const enabledContainers = computed(() => containers.value.filter((item) => flagValue(item.is_enabled) && item.capacity_ml));
const defaultDrinkTypeId = computed(() => {
  const explicitDefault = drinkTypes.value.find((item) => flagValue(item.is_default));
  if (explicitDefault) {
    return normalizedId(explicitDefault.id);
  }

  const water = drinkTypes.value.find((item) => item.name.trim().toLowerCase() === 'water');
  return normalizedId(water?.id ?? drinkTypes.value[0]?.id ?? null);
});
const drinkTypesMissing = computed(() => drinkTypes.value.length === 0);
const fallbackDrinkType = computed(() => findDrinkType(defaultDrinkTypeId.value));
const selectedCustomDrinkType = computed(() => findDrinkType(customDrinkTypeId.value) ?? fallbackDrinkType.value);
const customHydrationFactor = computed(() => hydrationFactorValue(selectedCustomDrinkType.value?.hydration_factor ?? 1));
const customEffectiveVolume = computed(() => Math.round(Math.max(Number(customVolume.value) || 0, 0) * customHydrationFactor.value));
const quickActionFormDrinkType = computed(() => findDrinkType(quickActionForm.value.drink_type_id) ?? fallbackDrinkType.value);
const quickActionFormHydrationFactor = computed(() => hydrationFactorValue(quickActionFormDrinkType.value?.hydration_factor ?? 1));
const quickActionUsesContainer = computed(() => quickActionInputMode.value === 'container');
const quickActionUsesDirectVolume = computed(() => quickActionInputMode.value === 'volume');
const editingQuickAction = computed(() => findQuickAction(quickActionForm.value.id));
const quickActionAllowsBlankVolume = computed(() => Boolean(editingQuickAction.value && isBuiltInCustomQuickAction(editingQuickAction.value)));
const quickActionSelectedContainer = computed(() => findContainer(quickActionForm.value.container_id));
const quickActionVolumeText = computed(() => textValue(quickActionForm.value.volume_ml));
const quickActionFormVolume = computed(() => {
  if (quickActionUsesContainer.value) {
    return quickActionSelectedContainer.value?.capacity_ml ?? null;
  }

  const parsed = parseOptionalMl(quickActionForm.value.volume_ml);
  return parsed !== null && parsed > 0 ? parsed : null;
});
const quickActionFormEffectiveVolume = computed(() => Math.round(Math.max(quickActionFormVolume.value ?? 0, 0) * quickActionFormHydrationFactor.value));
const customHydrationPreview = computed(() => `${hydrationFactorLabel(customHydrationFactor.value)} · ${effectiveVolumeLabel(Number(customVolume.value) || 0, customHydrationFactor.value)}`);
const quickActionHydrationPreview = computed(() => `${hydrationFactorLabel(quickActionFormHydrationFactor.value)} · ${effectiveVolumeLabel(quickActionFormVolume.value ?? 0, quickActionFormHydrationFactor.value)}`);
const drinkTypeFormFactor = computed(() => parseOptionalDecimal(drinkTypeForm.value.hydration_factor));
const drinkTypeFormFactorPreview = computed(() => (
  drinkTypeFormFactor.value === null
    ? 'Enter a valid hydration factor.'
    : hydrationFactorLabel(drinkTypeFormFactor.value)
));
const nfcUsesQuickAction = computed(() => nfcInputMode.value === 'quick-action');
const nfcUsesContainer = computed(() => nfcInputMode.value === 'container');
const nfcUsesDirectVolume = computed(() => nfcInputMode.value === 'volume');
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
const weeklyAverageMl = computed(() => Math.round(weekly.value.totals.effective_volume_ml / Math.max(weekly.value.days.length, 1)));
const weeklyDays = computed(() => weekly.value.days.map((day) => {
  const target = Math.max(day.target_ml || profile.value.daily_target_ml || 1, 1);
  const effective = Math.max(day.effective_volume_ml || day.volume_ml || 0, 0);
  const percent = Math.max(Math.round((effective / target) * 100), 0);

  return {
    ...day,
    label: dayLabel(day.date),
    effective,
    target,
    percent,
    barPercent: Math.min(percent, 100),
  };
}));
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

function clearFieldError(target: { value: FieldErrors }, field: string) {
  if (!(field in target.value)) {
    return;
  }

  const next = { ...target.value };
  delete next[field];
  target.value = next;
}

function textValue(value: unknown): string {
  if (typeof value === 'string') {
    return value;
  }

  if (value === null || value === undefined) {
    return '';
  }

  return String(value);
}

function parseOptionalMl(value: unknown): number | null {
  const text = textValue(value).trim();
  if (text === '') {
    return null;
  }

  const parsed = Number(text);
  return Number.isFinite(parsed) ? parsed : null;
}

function parseOptionalDecimal(value: unknown): number | null {
  const text = textValue(value).trim().replace(',', '.');
  if (text === '') {
    return null;
  }

  const parsed = Number(text);
  return Number.isFinite(parsed) ? parsed : null;
}

function normalizedId(value: unknown): number | null {
  const parsed = Number(value);
  return Number.isFinite(parsed) ? parsed : null;
}

function flagValue(value: unknown): boolean {
  if (typeof value === 'boolean') {
    return value;
  }

  if (typeof value === 'string') {
    const normalized = value.trim().toLowerCase();
    if (normalized === 'true') {
      return true;
    }

    if (normalized === 'false' || normalized === '') {
      return false;
    }
  }

  return Number(value) === 1;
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

// Push guards carry user-facing guidance; a plain Error would be masked as a generic message by toApiError.
function pushFailure(message: string): ApiError {
  return new ApiError(0, 'push_unavailable', 'unknown', message);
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

  if (nfcForm.value.action_type === 'log_intake' && nfcUsesDirectVolume.value) {
    const volume = Number(nfcForm.value.volume_ml);
    if (!Number.isFinite(volume) || volume < 1 || volume > 10000) {
      setFieldError(nfcErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    }
  }

  if (nfcForm.value.action_type === 'log_intake' && nfcUsesContainer.value && !nfcForm.value.container_id) {
    setFieldError(nfcErrors, 'container_id', 'Choose a container for container-based logging.');
  }

  return Object.keys(nfcErrors.value).length === 0;
}

function validateCustomForm(): boolean {
  clearFieldErrors(customErrors);

  const volume = Number(customVolume.value);
  if (!Number.isFinite(volume) || volume < 1 || volume > 10000) {
    setFieldError(customErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
  }

  if (!customDrinkTypeId.value) {
    setFieldError(customErrors, 'drink_type_id', 'Choose a drink type first.');
  }

  return Object.keys(customErrors.value).length === 0;
}

function validateQuickActionForm(): boolean {
  clearFieldErrors(quickActionErrors);

  if (quickActionForm.value.label.trim() === '') {
    setFieldError(quickActionErrors, 'label', 'Quick action name is required.');
  }

  if (quickActionUsesDirectVolume.value) {
    const volumeText = quickActionVolumeText.value.trim();
    const volume = parseOptionalMl(quickActionForm.value.volume_ml);
    if (volumeText === '' && !quickActionAllowsBlankVolume.value) {
      setFieldError(quickActionErrors, 'volume_ml', 'Enter a volume for Direct mode.');
    } else if (volumeText !== '' && (volume === null || volume < 1 || volume > 10000)) {
      setFieldError(quickActionErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    }
  }

  if (quickActionUsesContainer.value && !quickActionForm.value.container_id) {
    setFieldError(quickActionErrors, 'container_id', 'Choose a container for Container mode.');
  }

  if (!quickActionForm.value.drink_type_id) {
    setFieldError(quickActionErrors, 'drink_type_id', 'Choose a drink type.');
  }

  return Object.keys(quickActionErrors.value).length === 0;
}

function validateContainerForm(): boolean {
  clearFieldErrors(containerErrors);

  if (containerForm.value.name.trim() === '') {
    setFieldError(containerErrors, 'name', 'Container name is required.');
  }

  const capacityText = textValue(containerForm.value.capacity_ml).trim();
  const capacity = parseOptionalMl(containerForm.value.capacity_ml);
  if (capacityText !== '' && (capacity === null || capacity < 1 || capacity > 10000)) {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity must be blank or between 1 and 10000 ml.');
  }

  if (containerForm.value.is_enabled && capacityText === '') {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity is required before enabling a container.');
  }

  return Object.keys(containerErrors.value).length === 0;
}

function validateQuickActionVolumeField() {
  if (!quickActionUsesDirectVolume.value) {
    clearFieldError(quickActionErrors, 'volume_ml');
    return;
  }

  const volumeText = quickActionVolumeText.value.trim();
  const volume = parseOptionalMl(quickActionForm.value.volume_ml);

  if (volumeText === '') {
    if (quickActionAllowsBlankVolume.value) {
      clearFieldError(quickActionErrors, 'volume_ml');
    } else {
      setFieldError(quickActionErrors, 'volume_ml', 'Enter a volume for Direct mode.');
    }
    return;
  }

  if (volume === null || volume < 1 || volume > 10000) {
    setFieldError(quickActionErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return;
  }

  clearFieldError(quickActionErrors, 'volume_ml');
}

function validateContainerCapacityField() {
  const capacityText = textValue(containerForm.value.capacity_ml).trim();
  const capacity = parseOptionalMl(containerForm.value.capacity_ml);

  if (capacityText === '') {
    if (containerForm.value.is_enabled) {
      setFieldError(containerErrors, 'capacity_ml', 'Capacity is required before enabling a container.');
    } else {
      clearFieldError(containerErrors, 'capacity_ml');
    }
    return;
  }

  if (capacity === null || capacity < 1 || capacity > 10000) {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity must be blank or between 1 and 10000 ml.');
    return;
  }

  clearFieldError(containerErrors, 'capacity_ml');
}

function validateDrinkTypeForm(): boolean {
  clearFieldErrors(drinkTypeErrors);

  if (drinkTypeForm.value.name.trim() === '') {
    setFieldError(drinkTypeErrors, 'name', 'Drink type name is required.');
  }

  const factor = parseOptionalDecimal(drinkTypeForm.value.hydration_factor);
  if (factor === null || factor < 0.1 || factor > 2) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
  }

  return Object.keys(drinkTypeErrors.value).length === 0;
}

function validateDrinkTypeFactorField() {
  const factor = parseOptionalDecimal(drinkTypeForm.value.hydration_factor);

  if (factor === null || factor < 0.1 || factor > 2) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
    return;
  }

  clearFieldError(drinkTypeErrors, 'hydration_factor');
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
    setFieldError(nfcErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return true;
  }

  if (detail.includes('container_id')) {
    setFieldError(nfcErrors, 'container_id', 'Choose a container for container-based logging.');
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
    setFieldError(customErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return true;
  }

  if (detail.includes('drink_type_id')) {
    setFieldError(customErrors, 'drink_type_id', 'Choose a drink type first.');
    return true;
  }

  return false;
}

function applyQuickActionApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('label')) {
    setFieldError(quickActionErrors, 'label', 'Quick action name is required.');
    return true;
  }

  if (detail.includes('volume_ml')) {
    setFieldError(quickActionErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return true;
  }

  if (detail.includes('drink_type_id')) {
    setFieldError(quickActionErrors, 'drink_type_id', 'Choose a drink type.');
    return true;
  }

  if (detail.includes('container_id')) {
    setFieldError(quickActionErrors, 'container_id', 'Choose a container for Container mode.');
    return true;
  }

  return false;
}

function applyContainerApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('name')) {
    setFieldError(containerErrors, 'name', 'Container name is required.');
    return true;
  }

  if (detail.includes('capacity_ml')) {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity is required before enabling a container.');
    return true;
  }

  return false;
}

function applyDrinkTypeApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('name')) {
    setFieldError(drinkTypeErrors, 'name', 'Drink type name is required.');
    return true;
  }

  if (detail.includes('hydration_factor')) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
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

function resetQuickActionForm() {
  quickActionInputMode.value = 'volume';
  quickActionForm.value = {
    id: null,
    label: '',
    volume_ml: '250',
    drink_type_id: defaultDrinkTypeId.value,
    container_id: null,
    is_enabled: true,
  };
  clearFieldErrors(quickActionErrors);
}

function resetContainerForm() {
  containerForm.value = {
    id: null,
    name: '',
    capacity_ml: '250',
    is_enabled: true,
  };
  clearFieldErrors(containerErrors);
}

function resetDrinkTypeForm() {
  drinkTypeForm.value = {
    id: null,
    name: '',
    hydration_factor: '1.00',
    is_default: false,
  };
  clearFieldErrors(drinkTypeErrors);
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

function editQuickAction(action: QuickAction) {
  quickActionInputMode.value = action.container_id ? 'container' : 'volume';
  quickActionForm.value = {
    id: action.id,
    label: action.label,
    volume_ml: action.container_id ? '' : (action.volume_ml === null ? '' : String(action.volume_ml)),
    drink_type_id: action.drink_type_id ?? defaultDrinkTypeId.value,
    container_id: action.container_id,
    is_enabled: flagValue(action.is_enabled),
  };
  clearFieldErrors(quickActionErrors);
  openSettingsPanel(quickActionsDetails, action.container_id ? quickActionContainerInput : quickActionVolumeInput);
}

function editContainer(container: Container) {
  containerForm.value = {
    id: container.id,
    name: container.name,
    capacity_ml: container.capacity_ml === null ? '' : String(container.capacity_ml),
    is_enabled: flagValue(container.is_enabled),
  };
  clearFieldErrors(containerErrors);
  openSettingsPanel(containersDetails, containerCapacityInput);
}

function editDrinkType(drink: DrinkType) {
  drinkTypeForm.value = {
    id: drink.id,
    name: drink.name,
    hydration_factor: String(drink.hydration_factor),
    is_default: flagValue(drink.is_default),
  };
  clearFieldErrors(drinkTypeErrors);
  openSettingsPanel(drinkTypesDetails, drinkTypeNameInput);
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

function findDrinkType(drinkTypeId: number | string | null | undefined) {
  const targetId = normalizedId(drinkTypeId);
  return drinkTypes.value.find((item) => normalizedId(item.id) === targetId) ?? null;
}

function findContainer(containerId: number | string | null | undefined) {
  const targetId = normalizedId(containerId);
  return containers.value.find((item) => normalizedId(item.id) === targetId) ?? null;
}

function findQuickAction(quickActionId: number | string | null | undefined) {
  const targetId = normalizedId(quickActionId);
  return quickActions.value.find((item) => normalizedId(item.id) === targetId) ?? null;
}

function drinkTypeName(drinkTypeId: number | null | undefined, fallback = 'Water') {
  return findDrinkType(drinkTypeId)?.name ?? fallback;
}

function hydrationFactorValue(value: string | number | null | undefined) {
  return parseOptionalDecimal(value) ?? 1;
}

function hydrationFactorLabel(value: string | number | null | undefined) {
  return `${hydrationFactorValue(value).toFixed(2)}x hydration`;
}

function hydrationBadgeClass(value: string | number | null | undefined) {
  const factor = hydrationFactorValue(value);
  if (factor > 1) {
    return 'bg-emerald-100 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:ring-emerald-900/80';
  }

  if (factor < 1) {
    return 'bg-amber-100 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-900/80';
  }

  return 'bg-cyan-100 text-cyan-700 ring-1 ring-cyan-200 dark:bg-cyan-950/60 dark:text-cyan-200 dark:ring-cyan-900/80';
}

function effectiveVolumeLabel(volumeMl: number, factor: number) {
  const effectiveMl = Math.round(Math.max(volumeMl, 0) * factor);
  return `${formatVolume(effectiveMl)} effective`;
}

function isBuiltInCustomQuickAction(action: QuickAction) {
  // TODO: switch to backend-provided immutable flag when quick actions expose one.
  return action.label.trim().toLowerCase() === 'custom'
    && action.volume_ml === null
    && (action.icon ?? '').trim().toLowerCase() === 'plus';
}

function openNewQuickActionForm() {
  resetQuickActionForm();
  openSettingsPanel(quickActionsDetails, quickActionNameInput);
}

function setQuickActionInputMode(mode: QuickActionInputMode) {
  quickActionInputMode.value = mode;

  if (mode === 'container') {
    quickActionForm.value.volume_ml = '';
    quickActionForm.value.container_id = enabledContainers.value[0]?.id ?? null;
    clearFieldError(quickActionErrors, 'volume_ml');
    return;
  }

  const selectedCapacity = quickActionSelectedContainer.value?.capacity_ml ?? null;
  quickActionForm.value.container_id = null;
  if (quickActionVolumeText.value.trim() === '') {
    quickActionForm.value.volume_ml = selectedCapacity ? String(selectedCapacity) : (quickActionAllowsBlankVolume.value ? '' : '250');
  }
  clearFieldError(quickActionErrors, 'container_id');
}

function quickActionSubtitle(action: QuickAction) {
  const container = findContainer(action.container_id);
  if (container?.capacity_ml) {
    return `${container.name} (${formatVolume(container.capacity_ml)})`;
  }

  if (action.volume_ml) {
    return formatVolume(action.volume_ml);
  }

  return 'Custom amount';
}

function eventMeta(event: IntakeEvent) {
  const parts = [drinkTypeName(event.drink_type_id, event.drink_type_name || 'Water')];

  if (hydrationFactorValue(event.hydration_factor) !== 1) {
    parts.push(hydrationFactorLabel(event.hydration_factor));
  }

  if (event.container_name) {
    parts.push(event.container_name);
  }

  return parts.join(' · ');
}

function nfcTagMeta(tag: NfcTag) {
  const action = findQuickAction(tag.quick_action_id);
  const parts = [action ? action.label : (tag.volume_ml ? formatVolume(tag.volume_ml) : 'Custom amount')];

  if (!action) {
    parts.push(drinkTypeName(tag.drink_type_id));
    const container = findContainer(tag.container_id);
    if (container) {
      parts.push(container.name);
    }
  }

  return parts.join(' · ');
}

function suggestQuickActionIcon(label: string, volumeMl: number | null) {
  const normalized = label.toLowerCase();
  if (normalized.includes('bottle') || (volumeMl !== null && volumeMl >= 500)) return 'bottle';
  if (normalized.includes('glass') || normalized.includes('cup') || normalized.includes('tea')) return 'glass-water';
  if (volumeMl === null) return 'plus';
  return 'sip';
}

function suggestQuickActionColor(drinkTypeId: number | null) {
  return findDrinkType(drinkTypeId)?.color ?? '#1479f2';
}

function openSettingsPanel(panel: { value: HTMLDetailsElement | null }, focusTarget?: { value: HTMLElement | null }) {
  nextTick(() => {
    panel.value?.setAttribute('open', 'open');

    window.requestAnimationFrame(() => {
      const target = focusTarget?.value ?? panel.value;
      target?.scrollIntoView({ block: 'center', behavior: 'smooth' });
      focusTarget?.value?.focus({ preventScroll: true });
    });
  });
}

// The shown URL belongs to the tag just created, not to the settings being edited next.
watch(nfcForm, () => {
  createdNfcTag.value = null;
}, { deep: true });

function setNfcInputMode(mode: 'volume' | 'container' | 'quick-action') {
  nfcInputMode.value = mode;

  if (mode === 'quick-action') {
    nfcForm.value.quick_action_id = volumeQuickActions.value[0]?.id ?? null;
    nfcForm.value.container_id = null;
    return;
  }

  nfcForm.value.quick_action_id = null;

  if (mode === 'container') {
    nfcForm.value.container_id = enabledContainers.value[0]?.id ?? null;
    nfcForm.value.volume_ml = enabledContainers.value[0]?.capacity_ml ?? nfcForm.value.volume_ml;
    return;
  }

  nfcForm.value.container_id = null;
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

function emptyStats(): StatsPayload {
  const todayDate = isoDate(new Date());

  return {
    profile: profile.value,
    range: { start_date: todayDate, end_date: todayDate, timezone: profile.value.timezone || 'UTC' },
    totals: { volume_ml: 0, effective_volume_ml: 0, target_ml: profile.value.daily_target_ml || 2000, percent: 0 },
    days: [],
    events: [],
  };
}

function isoDate(value: Date): string {
  const year = value.getFullYear();
  const month = String(value.getMonth() + 1).padStart(2, '0');
  const day = String(value.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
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

function dayLabel(dateString: string) {
  const todayDate = isoDate(new Date());
  if (dateString === todayDate) {
    return 'Today';
  }

  return new Date(`${dateString}T00:00:00`).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' });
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
    throw pushFailure('Browser does not support push notifications.');
  }

  let registration: ServiceWorkerRegistration;

  try {
    registration = await navigator.serviceWorker.register(serviceWorkerPath(), {
      scope: serviceWorkerScope(),
    });
    await navigator.serviceWorker.ready;
  } catch {
    throw pushFailure('Service worker not available.');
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
    customDrinkTypeId.value = defaultDrinkTypeId.value;
    nfcForm.value.drink_type_id = defaultDrinkTypeId.value;
    if (nfcUsesContainer.value && !nfcForm.value.container_id) {
      nfcForm.value.container_id = enabledContainers.value[0]?.id ?? null;
    }
    if (quickActionForm.value.id === null) {
      quickActionForm.value.drink_type_id = defaultDrinkTypeId.value;
    }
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
  if (!action.volume_ml && !action.container_id) {
    customOpen.value = true;
    customDrinkTypeId.value = action.drink_type_id ?? defaultDrinkTypeId.value;
    customContainerId.value = action.container_id ?? null;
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
    customContainerId.value = null;
    customDrinkTypeId.value = defaultDrinkTypeId.value;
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
      quick_action_id: nfcUsesQuickAction.value ? (nfcForm.value.quick_action_id || null) : null,
      volume_ml: nfcUsesDirectVolume.value ? nfcForm.value.volume_ml : null,
      drink_type_id: nfcUsesQuickAction.value ? null : nfcForm.value.drink_type_id,
      container_id: nfcUsesContainer.value ? nfcForm.value.container_id : null,
      custom_url: nfcForm.value.mode === 'custom_url_redirect' || nfcForm.value.action_type === 'custom_url'
        ? nfcForm.value.custom_url
        : null,
    };
    const response = await api.createNfcTag(payload);
    createdNfcTag.value = response.item;
    nfcTags.value = (await api.nfcTags()).items;
  }, {
    successMessage: 'NFC tag created.',
    onError: applyNfcApiValidation,
  });

  if (success) {
    clearFieldErrors(nfcErrors);
  }
}

async function toggleNfcTag(tag: NfcTag) {
  const enable = !flagValue(tag.is_enabled);
  await runMutation('toggle-nfc-tag', async () => {
    await api.updateNfcTag(tag.id, { is_enabled: enable ? 1 : 0 });
    nfcTags.value = (await api.nfcTags()).items;
  }, {
    successMessage: enable ? 'NFC tag turned on.' : 'NFC tag turned off.',
  });
}

async function toggleQuickAction(action: QuickAction) {
  const enable = !flagValue(action.is_enabled);
  await runMutation('toggle-quick-action', async () => {
    await api.updateQuickAction(action.id, { is_enabled: enable ? 1 : 0 });
    quickActions.value = (await api.quickActions()).items;
  }, {
    successMessage: enable ? 'Quick action turned on.' : 'Quick action turned off.',
  });
}

async function deleteNfcTag(tag: NfcTag) {
  if (!window.confirm(`Delete NFC tag "${tag.label}"? Its URL stops working for good. Logged drinks are kept.`)) {
    return;
  }

  await runMutation('delete-nfc-tag', async () => {
    await api.deleteNfcTag(tag.id);
    if (createdNfcTag.value?.id === tag.id) {
      createdNfcTag.value = null;
    }
    nfcTags.value = (await api.nfcTags()).items;
  }, {
    successMessage: 'NFC tag deleted.',
  });
}

async function subscribeToPush() {
  pushLoading.value = true;
  pushError.value = '';
  pushNotice.value = '';

  try {
    updatePushSupportState();

    if (!pushSupported.value) {
      throw pushFailure('Push notifications are not supported in this browser or context.');
    }

    if (pushConfig.value === null) {
      await loadPushState();
    }

    if (!pushConfigured.value || !pushConfig.value) {
      throw pushFailure('Push notifications are not configured on server. Missing VAPID config.');
    }

    if (pushPermission.value === 'denied') {
      throw pushFailure('Notification permission denied. Enable notifications in browser settings and try again.');
    }

    if (pushPermission.value !== 'granted') {
      const permission = await Notification.requestPermission();
      pushPermission.value = permission;

      if (permission === 'denied') {
        throw pushFailure('Notification permission denied. Enable notifications in browser settings and try again.');
      }

      if (permission !== 'granted') {
        throw pushFailure('Notification permission was not granted.');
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
      throw pushFailure('Browser returned invalid push subscription payload.');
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
      throw pushFailure('Push notifications are not supported in this browser or context.');
    }

    const browserSubscription = pushDeviceSubscription.value ?? await syncCurrentDeviceSubscription();
    const endpoint = browserSubscription?.endpoint ?? null;
    const backendSubscription = endpoint
      ? pushSubscriptions.value.find((item) => item.endpoint === endpoint) ?? null
      : null;

    if (browserSubscription === null && backendSubscription === null) {
      throw pushFailure('No current device push subscription found to remove.');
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

async function saveQuickAction() {
  if (!validateQuickActionForm()) {
    return;
  }

  const editingId = quickActionForm.value.id;
  const volumeText = quickActionVolumeText.value.trim();
  const volumeMl = quickActionUsesContainer.value
    ? null
    : (volumeText === '' ? null : parseOptionalMl(quickActionForm.value.volume_ml));
  const containerId = quickActionUsesContainer.value ? (quickActionForm.value.container_id || null) : null;

  const success = await runMutation(editingId ? 'update-quick-action' : 'create-quick-action', async () => {
    const payload = {
      label: quickActionForm.value.label.trim(),
      volume_ml: volumeMl,
      drink_type_id: quickActionForm.value.drink_type_id,
      container_id: containerId,
      icon: suggestQuickActionIcon(quickActionForm.value.label.trim(), volumeMl ?? quickActionSelectedContainer.value?.capacity_ml ?? null),
      color: suggestQuickActionColor(quickActionForm.value.drink_type_id),
      is_enabled: quickActionForm.value.is_enabled,
      sort_order: editingId
        ? quickActions.value.find((item) => item.id === editingId)?.sort_order ?? 0
        : ((Math.max(0, ...quickActions.value.map((item) => item.sort_order)) || 0) + 10),
    };

    if (editingId) {
      await api.updateQuickAction(editingId, payload);
    } else {
      await api.createQuickAction(payload);
    }

    quickActions.value = (await api.quickActions()).items;
    await refreshStats();
  }, {
    successMessage: editingId ? 'Quick action saved.' : 'Quick action created.',
    onError: applyQuickActionApiValidation,
  });

  if (success) {
    resetQuickActionForm();
  }
}

async function saveContainer() {
  if (!validateContainerForm()) {
    return;
  }

  const editingId = containerForm.value.id;
  const capacityText = textValue(containerForm.value.capacity_ml).trim();
  const payload = {
    name: containerForm.value.name.trim(),
    capacity_ml: capacityText === '' ? null : parseOptionalMl(containerForm.value.capacity_ml),
    is_enabled: containerForm.value.is_enabled,
    sort_order: editingId ? undefined : ((containers.value.length + 1) * 10),
  };

  const success = await runMutation(editingId ? 'update-container' : 'create-container', async () => {
    if (editingId) {
      await api.updateContainer(editingId, payload);
    } else {
      await api.createContainer(payload);
    }

    containers.value = (await api.containers()).items;
  }, {
    successMessage: editingId ? 'Container saved.' : 'Container created.',
    onError: applyContainerApiValidation,
  });

  if (success) {
    resetContainerForm();
  }
}

async function deleteContainer(container: Container) {
  if (!window.confirm(`Delete container "${container.name}"?`)) {
    return;
  }

  const success = await runMutation('delete-container', async () => {
    await api.deleteContainer(container.id);
    containers.value = (await api.containers()).items;
  }, {
    successMessage: 'Container deleted.',
  });

  if (success && containerForm.value.id === container.id) {
    resetContainerForm();
  }
}

async function saveDrinkType() {
  if (!validateDrinkTypeForm()) {
    return;
  }

  const editingId = drinkTypeForm.value.id;
  const hydrationFactor = parseOptionalDecimal(drinkTypeForm.value.hydration_factor);
  if (hydrationFactor === null) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
    return;
  }

  const payload = {
    name: drinkTypeForm.value.name.trim(),
    hydration_factor: hydrationFactor,
    is_default: drinkTypeForm.value.is_default,
    color: editingId ? undefined : '#1479f2',
    sort_order: editingId ? undefined : ((drinkTypes.value.length + 1) * 10),
  };

  const success = await runMutation(editingId ? 'update-drink-type' : 'create-drink-type', async () => {
    if (editingId) {
      await api.updateDrinkType(editingId, payload);
    } else {
      await api.createDrinkType(payload);
    }

    drinkTypes.value = (await api.drinkTypes()).items;
    if (!customDrinkTypeId.value) {
      customDrinkTypeId.value = defaultDrinkTypeId.value;
    }
  }, {
    successMessage: editingId ? 'Drink type saved.' : 'Drink type created.',
    onError: applyDrinkTypeApiValidation,
  });

  if (success) {
    resetDrinkTypeForm();
  }
}

async function deleteDrinkType(drink: DrinkType) {
  if (!window.confirm(`Delete drink type "${drink.name}"?`)) {
    return;
  }

  const success = await runMutation('delete-drink-type', async () => {
    await api.deleteDrinkType(drink.id);
    drinkTypes.value = (await api.drinkTypes()).items;
  }, {
    successMessage: 'Drink type deleted.',
  });

  if (success && drinkTypeForm.value.id === drink.id) {
    resetDrinkTypeForm();
  }
}

async function deleteQuickAction(action: QuickAction) {
  if (isBuiltInCustomQuickAction(action)) {
    showToast('info', 'Built-in Custom action cannot be deleted.');
    return;
  }

  if (!window.confirm(`Delete quick action "${action.label}"?`)) {
    return;
  }

  const success = await runMutation('delete-quick-action', async () => {
    await api.deleteQuickAction(action.id);
    quickActions.value = (await api.quickActions()).items;
  }, {
    successMessage: 'Quick action deleted.',
  });

  if (success && quickActionForm.value.id === action.id) {
    resetQuickActionForm();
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

const systemDarkQuery = window.matchMedia('(prefers-color-scheme: dark)');

function syncSystemDark() {
  systemDark.value = systemDarkQuery.matches;
}

// Set on <html> because Tailwind's dark: utilities only match descendants of .dark.
watchEffect(() => {
  document.documentElement.classList.toggle('dark', isDark.value);
});

onMounted(() => {
  systemDarkQuery.addEventListener('change', syncSystemDark);
  updatePushSupportState();
  loadAll();
  loadPushState();
  loadNotificationSettings();
  resetQuickActionForm();
  resetContainerForm();
  resetDrinkTypeForm();
});

onBeforeUnmount(() => {
  systemDarkQuery.removeEventListener('change', syncSystemDark);
  toastTimers.forEach((timerId) => window.clearTimeout(timerId));
  toastTimers.clear();
});
</script>

<template>
  <div class="text-ink transition-colors dark:text-slate-50">
    <ToastStack :toasts="toasts" @dismiss="dismissToast" />

    <div class="mx-auto flex h-[100dvh] w-full max-w-[720px] flex-col overflow-hidden">
      <main class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-8 pt-4 sm:px-5">
        <header class="mb-5 flex items-center justify-between gap-3">
          <div>
            <p class="text-sm font-semibold uppercase tracking-normal text-water">ISMENOS</p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-normal">{{ activeTitle }}</h1>
            <div v-if="loading" class="mt-2 h-4 w-24 animate-pulse rounded-full bg-slate-200 dark:bg-slate-800" />
            <p v-else class="mt-1 text-sm font-medium text-slate-500 dark:text-slate-400">{{ profile.display_name || 'Account' }}</p>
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

        <section v-show="activeTab === 'today'" class="space-y-4 pb-2">
          <template v-if="loading">
            <div class="rounded-[28px] border border-slate-200 bg-white p-5 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading dashboard…</p>
              <div class="mt-4 grid gap-4 sm:grid-cols-[minmax(0,240px),1fr]">
                <div class="h-[212px] animate-pulse rounded-[26px] bg-slate-100 dark:bg-slate-800" />
                <div class="space-y-3">
                  <div class="grid grid-cols-2 gap-3">
                    <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                    <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                  </div>
                  <div class="h-12 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                </div>
              </div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
              <div class="mb-3 h-5 w-24 animate-pulse rounded-full bg-slate-100 dark:bg-slate-800" />
              <div class="grid grid-cols-2 gap-3">
                <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
              </div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
              <div class="mb-3 h-5 w-20 animate-pulse rounded-full bg-slate-100 dark:bg-slate-800" />
              <div class="space-y-2">
                <div class="h-16 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800" />
                <div class="h-16 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800" />
              </div>
            </div>
          </template>
          <template v-else>
          <div class="overflow-hidden rounded-[28px] border border-sky-100 bg-gradient-to-br from-white via-sky-50 to-cyan-100 p-5 shadow-[0_18px_40px_rgba(14,116,144,0.14)] dark:border-slate-800 dark:bg-slate-900 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950 dark:shadow-calm">
            <div class="grid items-center gap-4 sm:grid-cols-[minmax(0,240px),1fr]">
              <div class="water-card relative mx-auto w-full max-w-[240px] rounded-[26px] border border-white/70 bg-white/80 p-4 shadow-[inset_0_1px_0_rgba(255,255,255,0.9),0_16px_30px_rgba(14,116,144,0.16)] backdrop-blur dark:border-slate-800/90 dark:bg-slate-900/90 dark:shadow-[inset_0_1px_0_rgba(255,255,255,0.04),0_16px_30px_rgba(15,23,42,0.45)]">
                <div class="relative overflow-hidden rounded-[22px] bg-gradient-to-b from-sky-50 via-cyan-50 to-blue-100 px-4 pb-5 pt-4 dark:from-slate-950 dark:via-slate-900 dark:to-slate-800">
                  <div class="water-fill absolute inset-x-0 bottom-0 rounded-b-[22px] bg-gradient-to-t from-cyan-500 via-sky-400 to-cyan-200 opacity-90" :style="{ height: `${todayVisualPercent}%` }" />
                  <div class="absolute inset-x-3 bottom-2 h-2 rounded-full bg-white/30 blur-sm dark:bg-sky-100/10" />
                  <div class="relative z-10 flex min-h-[176px] flex-col justify-between">
                    <div class="flex items-center justify-between">
                      <span class="inline-flex items-center gap-2 rounded-full bg-white/80 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.18em] text-sky-700 shadow-sm dark:bg-slate-900/70 dark:text-sky-200">Today</span>
                      <Droplet class="h-5 w-5 text-sky-500 dark:text-sky-300" />
                    </div>
                    <div>
                      <p class="text-4xl font-black tracking-tight text-slate-900 dark:text-white">{{ formatVolume(todayValue) }}</p>
                      <p class="mt-2 text-sm font-semibold text-slate-700 dark:text-slate-200">{{ todayPercent }}% of {{ formatVolume(todayTarget) }}</p>
                    </div>
                  </div>
                </div>
              </div>
              <div class="space-y-3">
                <div class="grid grid-cols-2 gap-3">
                  <div class="rounded-2xl border border-white/70 bg-white/75 px-3 py-3 shadow-sm backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
                    <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">Events</p>
                    <p class="mt-1 text-xl font-extrabold">{{ today.events.filter((event) => event.volume_ml > 0 && !event.undone_at).length }}</p>
                  </div>
                  <div class="rounded-2xl border border-white/70 bg-white/75 px-3 py-3 shadow-sm backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
                    <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">Remaining</p>
                    <p class="mt-1 text-xl font-extrabold">{{ formatVolume(Math.max(todayTarget - todayValue, 0)) }}</p>
                  </div>
                </div>
                <button
                  class="tap inline-flex w-full items-center justify-center gap-2 rounded-2xl border border-sky-200 bg-white/85 px-4 py-3 text-sm font-bold text-sky-800 shadow-sm transition hover:border-sky-300 hover:bg-white disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                  type="button"
                  :disabled="!lastUndoable || isSaving"
                  @click="undoLast"
                >
                  <Undo2 class="h-4 w-4" />
                  {{ isPending('undo-last') ? 'Undoing…' : 'Undo last event' }}
                </button>
              </div>
            </div>
          </div>

          <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex items-center justify-between">
              <div>
                <h2 class="text-lg font-extrabold">Quick log</h2>
                <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Fast taps for common drinks.</p>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
            <button
              v-for="action in activeQuickActions"
              :key="action.id"
              type="button"
              class="tap rounded-2xl border border-slate-200 bg-slate-50 p-4 text-left shadow-sm transition active:scale-[0.99] dark:border-slate-700 dark:bg-slate-800"
              :disabled="isSaving"
              @click="logAction(action)"
            >
              <component :is="quickIcon(action)" class="tint mb-4 h-7 w-7" :style="{ '--tint': action.color }" />
              <span class="block text-lg font-extrabold">{{ action.label }}</span>
              <span class="mt-1 block text-sm font-medium text-slate-500 dark:text-slate-400">{{ quickActionSubtitle(action) }}</span>
            </button>
          </div>
          </div>

          <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex items-center justify-between">
              <div>
                <h2 class="text-lg font-extrabold">Recent</h2>
                <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Latest intake on this account.</p>
              </div>
              <button class="tap grid place-items-center rounded-lg text-water" type="button" title="History" @click="activeTab = 'history'">
                <ChevronRight class="h-5 w-5" />
              </button>
            </div>
            <div class="space-y-2">
              <div v-for="event in activeEvents" :key="event.id" class="flex items-start justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div class="min-w-0">
                  <p class="font-bold">{{ event.quick_action_label || event.drink_type_name || 'Water' }}</p>
                  <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ eventMeta(event) }}</p>
                  <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">{{ formatTime(event) }} · {{ event.source }}</p>
                </div>
                <span class="font-extrabold text-water">{{ formatVolume(event.volume_ml) }}</span>
              </div>
              <div v-if="!activeEvents.length" class="rounded-lg bg-slate-50 px-3 py-8 text-center font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No events yet
              </div>
            </div>
          </div>
          </template>
        </section>

        <section v-show="activeTab === 'history'" class="space-y-4 pb-2">
          <template v-if="loading">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading history…</p>
              <div class="mt-4 space-y-3">
                <div class="h-12 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
              </div>
            </div>
          </template>
          <template v-else>
          <div class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-calm dark:border-slate-800 dark:bg-slate-900">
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
          <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-lg font-extrabold">Daily</h2>
            <div class="space-y-2">
              <div v-for="day in history.days.slice().reverse()" :key="day.date" class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800">
                <div class="mb-2 flex items-center justify-between">
                  <span class="font-bold">{{ dayLabel(day.date) }}</span>
                  <span class="font-extrabold text-water">{{ formatVolume(day.effective_volume_ml) }}</span>
                </div>
                <div class="h-2 overflow-hidden rounded bg-slate-200 dark:bg-slate-700">
                  <div class="h-full rounded bg-water" :style="{ width: `${Math.min(day.percent, 100)}%` }"></div>
                </div>
              </div>
              <div v-if="!history.days.length && !historyLoading" class="rounded-xl bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No history yet.
              </div>
              <div v-if="historyLoading" class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                Loading history…
              </div>
            </div>
          </div>
          <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 text-lg font-extrabold">Events</h2>
            <div class="space-y-2">
              <div v-for="event in history.events.filter((item) => item.volume_ml > 0 && !item.undone_at)" :key="event.id" class="flex items-start justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div class="min-w-0">
                  <p class="font-bold">{{ event.quick_action_label || event.drink_type_name || 'Water' }}</p>
                  <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ eventMeta(event) }}</p>
                  <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">{{ new Date(event.event_time.endsWith('Z') ? event.event_time : `${event.event_time}Z`).toLocaleDateString([], { month: 'short', day: 'numeric' }) }} · {{ formatTime(event) }} · {{ event.source }}</p>
                </div>
                <span class="font-extrabold text-water">{{ formatVolume(event.volume_ml) }}</span>
              </div>
              <div v-if="history.events.filter((item) => item.volume_ml > 0 && !item.undone_at).length === 0" class="rounded-xl bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No matching events in this range.
              </div>
            </div>
          </div>
          </template>
        </section>

        <section v-show="activeTab === 'stats'" class="space-y-4 pb-2">
          <template v-if="loading">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading stats…</p>
              <div class="mt-4 space-y-3">
                <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
                <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
              </div>
            </div>
          </template>
          <template v-else>
          <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-2">
              <h2 class="text-lg font-extrabold">Last 7 days</h2>
              <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Each bar shows progress toward your daily target.</p>
            </div>
            <div v-if="weeklyDays.length" class="space-y-3">
              <div
                v-for="day in weeklyDays"
                :key="day.date"
                class="rounded-2xl border border-slate-200/80 bg-slate-50/90 p-3 dark:border-slate-800 dark:bg-slate-950/60"
              >
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <p class="font-bold">{{ day.label }}</p>
                    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ formatVolume(day.effective) }} of {{ formatVolume(day.target) }}</p>
                  </div>
                  <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-xs font-bold text-white dark:bg-slate-100 dark:text-slate-900">{{ day.percent }}%</span>
                </div>
                <div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                  <div
                    class="h-full rounded-full bg-gradient-to-r from-cyan-500 via-sky-500 to-emerald-500 transition-all duration-500"
                    :style="{ width: `${day.barPercent}%` }"
                  />
                </div>
                <div class="mt-2 flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">
                  <span>{{ day.event_count }} events</span>
                  <span>{{ day.percent > 100 ? `${day.percent - 100}% over` : `${Math.max(100 - day.percent, 0)}% left` }}</span>
                </div>
              </div>
            </div>
            <div v-else class="rounded-2xl bg-slate-50 px-4 py-6 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
              No stats yet.
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Average</p>
              <p class="mt-2 text-2xl font-extrabold">{{ formatVolume(weeklyAverageMl) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
              <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Completion</p>
              <p class="mt-2 text-2xl font-extrabold">{{ weekly.totals.percent }}%</p>
            </div>
          </div>
          </template>
        </section>

        <section v-show="activeTab === 'settings'" class="space-y-4">
          <details ref="profileDetails" open class="group rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="mb-4 flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="text-lg font-extrabold">Profile</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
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
          </details>

          <details ref="pushDevicesDetails" class="group rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="mb-4 flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="flex items-center gap-2 text-lg font-extrabold"><Bell class="h-5 w-5 text-water" /> Push devices</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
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
          </details>

          <details ref="notificationDetails" class="group rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="text-lg font-extrabold">Notifications</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
            <div class="mt-4">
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
          </details>

          <details class="group rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="mb-4 flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="text-lg font-extrabold">Apprise Targets</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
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
          </details>

          <details class="group rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="mb-4 flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="text-lg font-extrabold">Daily Summary Rules</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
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
          </details>

          <details ref="quickActionsDetails" class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <div>
                <h2 class="text-lg font-extrabold">Quick Actions</h2>
                <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Shortcuts for Today screen and NFC pairing.</p>
              </div>
              <div class="flex items-center gap-2">
                <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click.prevent="openNewQuickActionForm">New action</button>
                <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
              </div>
            </summary>
            <div class="mt-4">
            <div class="mb-4">
              <h3 class="text-sm font-black uppercase tracking-[0.18em] text-slate-400 dark:text-slate-500">Create new action</h3>
            </div>
            <form class="space-y-3" @submit.prevent="saveQuickAction">
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
                <input
                  ref="quickActionNameInput"
                  v-model="quickActionForm.label"
                  :aria-invalid="quickActionErrors.label ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="quickActionErrors.label ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  type="text"
                >
                <p v-if="quickActionErrors.label" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.label }}</p>
              </label>
              <div class="grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-2 text-xs font-semibold sm:text-sm dark:bg-slate-800">
                <button class="tap rounded-lg px-3 py-2" :class="quickActionUsesDirectVolume ? 'bg-water text-white' : 'bg-white text-slate-700 dark:bg-slate-900 dark:text-slate-200'" type="button" :disabled="isSaving" @click="setQuickActionInputMode('volume')">Direct</button>
                <button class="tap rounded-lg px-3 py-2" :class="quickActionUsesContainer ? 'bg-water text-white' : 'bg-white text-slate-700 dark:bg-slate-900 dark:text-slate-200'" type="button" :disabled="isSaving" @click="setQuickActionInputMode('container')">Container</button>
              </div>
              <div class="grid grid-cols-2 gap-3">
                <label v-if="quickActionUsesDirectVolume" class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Volume</span>
                  <input
                    ref="quickActionVolumeInput"
                    v-model="quickActionForm.volume_ml"
                    :aria-invalid="quickActionErrors.volume_ml ? 'true' : 'false'"
                    :disabled="isSaving"
                    class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                    :class="quickActionErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]*"
                    @blur="validateQuickActionVolumeField"
                  >
                  <p v-if="quickActionErrors.volume_ml" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.volume_ml }}</p>
                </label>
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Drink type</span>
                  <select
                    v-model.number="quickActionForm.drink_type_id"
                    :aria-invalid="quickActionErrors.drink_type_id ? 'true' : 'false'"
                    :disabled="isSaving || drinkTypesMissing"
                    class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                    :class="quickActionErrors.drink_type_id ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  >
                    <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
                  </select>
                  <p v-if="quickActionErrors.drink_type_id" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.drink_type_id }}</p>
                </label>
              </div>
              <label v-if="quickActionUsesContainer" class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Container</span>
                <select ref="quickActionContainerInput" v-model.number="quickActionForm.container_id" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="quickActionErrors.container_id ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" :disabled="isSaving || enabledContainers.length === 0">
                  <option :value="null">Choose container</option>
                  <option v-for="container in enabledContainers" :key="container.id" :value="container.id">{{ container.name }} · {{ container.capacity_ml }} ml</option>
                </select>
                <p v-if="quickActionErrors.container_id" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.container_id }}</p>
              </label>
              <p v-if="quickActionUsesContainer && enabledContainers.length === 0" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                Add a container first to use Container mode.
              </p>
              <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <input v-model="quickActionForm.is_enabled" :disabled="isSaving" class="h-4 w-4" type="checkbox">
                Enabled
              </label>
              <p v-if="quickActionForm.drink_type_id && quickActionFormVolume !== null" class="text-sm font-medium text-slate-500 dark:text-slate-400">
                {{ quickActionHydrationPreview }}
              </p>
              <p v-else-if="quickActionUsesContainer && !quickActionForm.container_id" class="text-sm font-medium text-slate-500 dark:text-slate-400">
                Pick container to preview derived volume.
              </p>
              <p v-if="drinkTypesMissing" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
                No drink types found. Add Water, Tea, Coffee, or Sports drink first.
              </p>
              <div class="grid grid-cols-2 gap-3">
                <button class="tap flex items-center justify-center gap-2 rounded-lg bg-water px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving || drinkTypesMissing">
                  <Save class="h-5 w-5" />
                  {{ isPending(quickActionForm.id ? 'update-quick-action' : 'create-quick-action') ? 'Saving…' : (quickActionForm.id ? 'Save' : 'Create') }}
                </button>
                <button class="tap rounded-lg border border-slate-300 px-4 py-3 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetQuickActionForm">Cancel</button>
              </div>
            </form>
            <div class="mt-4 space-y-2">
              <h3 class="text-sm font-black uppercase tracking-[0.18em] text-slate-400 dark:text-slate-500">Existing actions</h3>
              <div v-if="quickActionsSorted.length === 0" class="rounded-lg bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                No quick actions yet.
              </div>
              <div v-for="action in quickActionsSorted" :key="action.id" class="rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                  <div class="flex min-w-0 gap-3 transition" :class="{ 'opacity-50 grayscale': !flagValue(action.is_enabled) }">
                    <component :is="quickIcon(action)" class="tint mt-0.5 h-6 w-6 shrink-0" :style="{ '--tint': action.color }" aria-hidden="true" />
                    <div class="min-w-0">
                      <p class="font-bold">{{ action.label }}</p>
                      <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ quickActionSubtitle(action) }}</p>
                      <div class="mt-1 flex flex-wrap items-center gap-2">
                        <p class="text-xs font-semibold" :class="flagValue(action.is_enabled) ? 'text-water' : 'text-slate-500 dark:text-slate-400'">{{ flagValue(action.is_enabled) ? 'Enabled' : 'Disabled' }}</p>
                        <span v-if="isBuiltInCustomQuickAction(action)" class="rounded-full bg-slate-200 px-2 py-0.5 text-[11px] font-bold text-slate-700 dark:bg-slate-700 dark:text-slate-200">Built-in</span>
                      </div>
                    </div>
                  </div>
                  <div class="flex shrink-0 items-center justify-end gap-2">
                    <ToggleSwitch :on="flagValue(action.is_enabled)" :label="`${action.label} enabled`" :disabled="isSaving" @toggle="toggleQuickAction(action)" />
                    <button class="tap inline-flex min-w-[84px] items-center justify-center rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="editQuickAction(action)">Edit</button>
                    <button v-if="!isBuiltInCustomQuickAction(action)" class="tap inline-flex min-w-[84px] items-center justify-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" type="button" :disabled="isSaving" @click="deleteQuickAction(action)">
                      <Trash2 class="h-4 w-4" />
                      Delete
                    </button>
                  </div>
                </div>
              </div>
            </div>
            </div>
          </details>

          <details ref="nfcDetails" class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="flex items-center gap-2 text-lg font-extrabold"><Radio class="h-5 w-5 text-water" /> NFC</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
            <div class="mt-4">
            <form class="space-y-3" @submit.prevent="createNfcTag">
              <input v-model="nfcForm.label" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" type="text" aria-label="NFC label">
              <div class="grid grid-cols-2 gap-3">
                <select v-model="nfcForm.mode" class="tap rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="NFC mode">
                  <option v-for="(mode, value) in NFC_MODES" :key="value" :value="value">{{ mode.label }}</option>
                </select>
                <select
                  v-model="nfcForm.action_type"
                  :aria-invalid="nfcErrors.action_type ? 'true' : 'false'"
                  :disabled="isSaving"
                  class="tap rounded-lg border bg-white px-3 dark:bg-slate-950"
                  :class="nfcErrors.action_type ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                  aria-label="NFC action"
                >
                  <option v-for="(label, value) in NFC_ACTIONS" :key="value" :value="value">{{ label }}</option>
                </select>
              </div>
              <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ nfcForm.action_type === 'custom_url' ? NFC_MODES.custom_url_redirect.hint : NFC_MODES[nfcForm.mode].hint }}</p>
              <p v-if="nfcErrors.action_type" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.action_type }}</p>
              <div v-if="nfcForm.action_type === 'log_intake'" class="grid grid-cols-3 gap-2 rounded-lg bg-slate-50 p-2 text-xs font-semibold sm:text-sm dark:bg-slate-800">
                <button class="tap whitespace-nowrap rounded-lg px-2 py-2" :class="nfcUsesDirectVolume ? 'bg-water text-white' : 'bg-white text-slate-700 dark:bg-slate-900 dark:text-slate-200'" type="button" :disabled="isSaving" @click="setNfcInputMode('volume')">Direct</button>
                <button class="tap rounded-lg px-3 py-2" :class="nfcUsesContainer ? 'bg-water text-white' : 'bg-white text-slate-700 dark:bg-slate-900 dark:text-slate-200'" type="button" :disabled="isSaving" @click="setNfcInputMode('container')">Container</button>
                <button class="tap whitespace-nowrap rounded-lg px-2 py-2" :class="nfcUsesQuickAction ? 'bg-water text-white' : 'bg-white text-slate-700 dark:bg-slate-900 dark:text-slate-200'" type="button" :disabled="isSaving" @click="setNfcInputMode('quick-action')">Quick</button>
              </div>
              <p v-if="nfcUsesDirectVolume && nfcForm.action_type === 'log_intake'" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">Log a fixed amount.</p>
              <select v-if="nfcUsesQuickAction && nfcForm.action_type === 'log_intake'" v-model.number="nfcForm.quick_action_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Quick action">
                <option v-for="action in volumeQuickActions" :key="action.id" :value="action.id">{{ action.label }} · {{ quickActionSubtitle(action) }}</option>
              </select>
              <p v-if="nfcUsesQuickAction && nfcForm.action_type === 'log_intake'" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                Use a saved quick action.
              </p>
              <input
                v-if="nfcUsesDirectVolume && nfcForm.action_type === 'log_intake'"
                v-model.number="nfcForm.volume_ml"
                :aria-invalid="nfcErrors.volume_ml ? 'true' : 'false'"
                :disabled="isSaving"
                class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
                :class="nfcErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
                type="number"
                min="1"
                max="10000"
                aria-label="NFC volume"
              >
              <select v-if="(nfcUsesDirectVolume || nfcUsesContainer) && nfcForm.action_type === 'log_intake'" v-model.number="nfcForm.drink_type_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving || drinkTypesMissing" aria-label="NFC drink type">
                <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
              </select>
              <select v-if="nfcUsesContainer && nfcForm.action_type === 'log_intake' && enabledContainers.length > 0" v-model.number="nfcForm.container_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="NFC container">
                <option v-for="container in enabledContainers" :key="container.id" :value="container.id">{{ container.name }} · {{ container.capacity_ml }} ml</option>
              </select>
              <p v-if="nfcUsesContainer && nfcForm.action_type === 'log_intake' && enabledContainers.length === 0" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">No enabled containers yet.</p>
              <p v-if="nfcUsesContainer && nfcForm.action_type === 'log_intake'" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                Log one saved container.
              </p>
              <p v-if="nfcErrors.volume_ml" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.volume_ml }}</p>
              <p v-if="nfcErrors.container_id" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.container_id }}</p>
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
              <div v-if="createdNfcTag" class="rounded-lg bg-slate-50 p-3 text-sm font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200" role="status">
                <p class="text-slate-500 dark:text-slate-400">URL for "{{ createdNfcTag.label }}". Copy it now: it is shown only once and disappears when you change the form.</p>
                <p class="mt-1 break-all">{{ createdNfcTag.short_url }}</p>
              </div>
              <div class="space-y-2">
                <div v-for="tag in nfcTags" :key="tag.id" class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <div class="min-w-0 transition" :class="{ 'opacity-50 grayscale': !flagValue(tag.is_enabled) }">
                    <p class="truncate font-bold">{{ tag.label }}</p>
                    <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ nfcTagMeta(tag) }}</p>
                    <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ NFC_MODES[tag.mode]?.label ?? tag.mode }} · {{ NFC_ACTIONS[tag.action_type] ?? tag.action_type }} · <span :class="flagValue(tag.is_enabled) ? 'text-mint' : ''">{{ flagValue(tag.is_enabled) ? 'On' : 'Off' }}</span></p>
                  </div>
                  <div class="flex shrink-0 items-center gap-2">
                    <ToggleSwitch :on="flagValue(tag.is_enabled)" :label="`${tag.label} enabled`" :disabled="isSaving" @toggle="toggleNfcTag(tag)" />
                    <button class="tap inline-flex min-w-[84px] items-center justify-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" type="button" :disabled="isSaving" :aria-label="`Delete ${tag.label}`" @click="deleteNfcTag(tag)">
                      <Trash2 class="h-4 w-4" />
                      Delete
                    </button>
                  </div>
                </div>
              </div>
            </form>
            </div>
          </details>

          <details ref="containersDetails" class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="text-lg font-extrabold">Containers</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
            <div class="mt-3 space-y-3">
              <form class="space-y-3" @submit.prevent="saveContainer">
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
                  <input ref="containerNameInput" v-model="containerForm.name" :aria-invalid="containerErrors.name ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="containerErrors.name ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text">
                  <p v-if="containerErrors.name" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ containerErrors.name }}</p>
                </label>
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Capacity</span>
                  <input ref="containerCapacityInput" v-model="containerForm.capacity_ml" :aria-invalid="containerErrors.capacity_ml ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="containerErrors.capacity_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text" inputmode="numeric" pattern="[0-9]*" aria-label="Container capacity" @blur="validateContainerCapacityField">
                  <p v-if="containerErrors.capacity_ml" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ containerErrors.capacity_ml }}</p>
                </label>
                <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                  <input v-model="containerForm.is_enabled" :disabled="isSaving" class="h-4 w-4" type="checkbox">
                  Enabled
                </label>
                <div class="grid grid-cols-2 gap-3">
                  <button class="tap flex items-center justify-center gap-2 rounded-lg bg-water px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">
                    <Save class="h-5 w-5" />
                    {{ isPending(containerForm.id ? 'update-container' : 'create-container') ? 'Saving…' : (containerForm.id ? 'Save' : 'Create') }}
                  </button>
                  <button class="tap rounded-lg border border-slate-300 px-4 py-3 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetContainerForm">Cancel</button>
                </div>
              </form>
              <div v-for="container in containers" :key="container.id" class="rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div class="flex items-start justify-between gap-3">
                  <div class="flex min-w-0 gap-3">
                    <component :is="containerIcon(container.name, container.capacity_ml)" class="mt-0.5 h-6 w-6 shrink-0 text-water" aria-hidden="true" />
                    <div class="min-w-0">
                      <p class="font-bold">{{ container.name }}</p>
                      <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ container.capacity_ml ? `${container.capacity_ml} ml` : 'No capacity set' }}</p>
                      <p class="mt-1 text-xs font-semibold" :class="flagValue(container.is_enabled) ? 'text-water' : 'text-slate-500 dark:text-slate-400'">{{ flagValue(container.is_enabled) ? 'Enabled' : 'Disabled' }}</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="editContainer(container)">Edit</button>
                    <button class="tap flex items-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" type="button" :disabled="isSaving" @click="deleteContainer(container)">
                      <Trash2 class="h-4 w-4" />
                      Delete
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </details>

          <details ref="drinkTypesDetails" class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
              <h2 class="text-lg font-extrabold">Drink types</h2>
              <ChevronRight class="h-5 w-5 text-slate-400 transition group-open:rotate-90" />
            </summary>
            <div class="mt-3 space-y-3">
              <form class="space-y-3" @submit.prevent="saveDrinkType">
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
                  <input ref="drinkTypeNameInput" v-model="drinkTypeForm.name" :aria-invalid="drinkTypeErrors.name ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="drinkTypeErrors.name ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text">
                  <p v-if="drinkTypeErrors.name" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ drinkTypeErrors.name }}</p>
                </label>
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Hydration factor</span>
                  <input v-model="drinkTypeForm.hydration_factor" :aria-invalid="drinkTypeErrors.hydration_factor ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="drinkTypeErrors.hydration_factor ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text" inputmode="decimal" @blur="validateDrinkTypeFactorField">
                  <p v-if="drinkTypeErrors.hydration_factor" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ drinkTypeErrors.hydration_factor }}</p>
                </label>
                <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                  <input v-model="drinkTypeForm.is_default" :disabled="isSaving" class="h-4 w-4" type="checkbox">
                  Default drink
                </label>
                <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ drinkTypeFormFactorPreview }}</p>
                <div class="grid grid-cols-2 gap-3">
                  <button class="tap flex items-center justify-center gap-2 rounded-lg bg-water px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">
                    <Save class="h-5 w-5" />
                    {{ isPending(drinkTypeForm.id ? 'update-drink-type' : 'create-drink-type') ? 'Saving…' : (drinkTypeForm.id ? 'Save' : 'Create') }}
                  </button>
                  <button class="tap rounded-lg border border-slate-300 px-4 py-3 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetDrinkTypeForm">Cancel</button>
                </div>
              </form>
              <div v-if="drinkTypesMissing" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
                No drink types found. Recommended defaults: Water 1.0, Tea 0.9, Coffee 0.8, Sports drink 1.0.
              </div>
              <div v-for="drink in drinkTypes" :key="drink.id" class="rounded-2xl border border-slate-200 bg-gradient-to-r from-white to-slate-50 px-3 py-3 shadow-sm transition dark:border-slate-700 dark:from-slate-900 dark:to-slate-800">
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0 flex-1">
                    <span class="flex items-center gap-2 font-bold">
                      <component :is="drinkIcon(drink.name)" class="tint h-5 w-5 shrink-0" :style="{ '--tint': drink.color }" aria-hidden="true" />
                      <span class="truncate">{{ drink.name }}</span>
                    </span>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                      <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold" :class="hydrationBadgeClass(drink.hydration_factor)">
                        <Droplet class="h-3.5 w-3.5" />
                        {{ hydrationFactorValue(drink.hydration_factor).toFixed(2) }}x
                      </span>
                      <span v-if="flagValue(drink.is_default)" class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-200">Default</span>
                      <span class="inline-flex items-center gap-1 rounded-full bg-cyan-100 px-2.5 py-1 text-xs font-bold text-cyan-700 dark:bg-cyan-950/60 dark:text-cyan-200">
                        <CupSoda class="h-3.5 w-3.5" />
                        Custom
                      </span>
                      <span class="inline-flex items-center gap-1 rounded-full bg-violet-100 px-2.5 py-1 text-xs font-bold text-violet-700 dark:bg-violet-950/60 dark:text-violet-200">
                        <BarChart3 class="h-3.5 w-3.5" />
                        Quick
                      </span>
                    </div>
                  </div>
                  <div class="flex shrink-0 items-center gap-2">
                    <button class="tap inline-flex min-w-[84px] items-center justify-center rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold transition hover:border-slate-400 dark:border-slate-700" type="button" :disabled="isSaving" @click="editDrinkType(drink)">Edit</button>
                    <button class="tap inline-flex min-w-[84px] items-center justify-center gap-2 rounded-xl border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 transition hover:border-rose-400 dark:border-rose-800 dark:text-rose-300" type="button" :disabled="isSaving" @click="deleteDrinkType(drink)">
                      <Trash2 class="h-4 w-4" />
                      Delete
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </details>
        </section>
      </main>

      <nav class="shrink-0 border-t border-slate-200 bg-white/95 px-3 pb-[calc(env(safe-area-inset-bottom)+10px)] pt-2 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95">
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
      <div class="w-full max-w-[520px] rounded-2xl bg-white p-4 shadow-calm dark:bg-slate-900">
        <h2 class="mb-1 text-lg font-extrabold">Custom intake</h2>
        <p class="mb-4 text-sm font-medium text-slate-500 dark:text-slate-400">Pick drink type and optional container before logging.</p>
        <form class="space-y-3" @submit.prevent="logCustom">
          <input
            v-model.number="customVolume"
            :aria-invalid="customErrors.volume_ml ? 'true' : 'false'"
            :disabled="isSaving"
            class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
            :class="customErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
            type="number"
            min="1"
            max="10000"
            aria-label="Custom volume"
          >
          <p v-if="customErrors.volume_ml" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ customErrors.volume_ml }}</p>
          <div v-if="drinkTypesMissing" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
            No drink types found. Add Water, Tea, Coffee, or Sports drink in Settings first.
          </div>
          <select v-model.number="customDrinkTypeId" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Drink type">
            <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
          </select>
          <p v-if="customErrors.drink_type_id" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ customErrors.drink_type_id }}</p>
          <p v-else-if="customDrinkTypeId" class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ customHydrationPreview }}</p>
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
