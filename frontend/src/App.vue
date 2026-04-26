<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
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
  Undo2,
  UserRound,
} from 'lucide-vue-next';
import { api, type Container, type DrinkType, type IntakeEvent, type NfcTag, type Profile, type PushConfig, type PushSubscriptionItem, type QuickAction, type StatsPayload } from './api';
import ProgressRing from './components/ProgressRing.vue';
import WeeklyChart from './components/WeeklyChart.vue';

type Tab = 'today' | 'history' | 'stats' | 'settings';
type PushPermissionState = NotificationPermission | 'unsupported';

const activeTab = ref<Tab>('today');
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const notice = ref('');
const systemDark = ref(false);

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
const pushLoading = ref(false);
const pushError = ref('');
const pushNotice = ref('');
const pushSupported = ref(false);
const pushPermission = ref<PushPermissionState>('unsupported');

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

const isDark = computed(() => profile.value.theme === 'dark' || (profile.value.theme === 'system' && systemDark.value));
const todayValue = computed(() => today.value.totals.effective_volume_ml);
const todayTarget = computed(() => today.value.totals.target_ml || profile.value.daily_target_ml);
const todayPercent = computed(() => Math.min(999, Math.round((todayValue.value / Math.max(todayTarget.value, 1)) * 100)));
const activeEvents = computed(() => today.value.events.filter((event) => event.volume_ml > 0 && !event.undone_at).slice(0, 5));
const lastUndoable = computed(() => today.value.events.find((event) => event.volume_ml > 0 && !event.undone_at));
const volumeQuickActions = computed(() => quickActions.value.filter((item) => item.volume_ml));
const enabledContainers = computed(() => containers.value.filter((item) => item.is_enabled && item.capacity_ml));
const pushConfigured = computed(() => Boolean(pushConfig.value?.enabled && pushConfig.value.public_key));
const pushIsSubscribed = computed(() => pushSubscriptions.value.length > 0);
const pushSupportLabel = computed(() => (pushSupported.value ? 'Supported' : 'Unsupported'));
const pushPermissionLabel = computed(() => {
  if (pushPermission.value === 'unsupported') return 'Unsupported';
  return pushPermission.value.charAt(0).toUpperCase() + pushPermission.value.slice(1);
});
const pushSubscriptionLabel = computed(() => (pushIsSubscribed.value ? 'Subscribed' : 'Not subscribed'));

const tabs: Array<{ id: Tab; label: string; icon: typeof Home }> = [
  { id: 'today', label: 'Today', icon: Home },
  { id: 'history', label: 'History', icon: History },
  { id: 'stats', label: 'Stats', icon: BarChart3 },
  { id: 'settings', label: 'Settings', icon: Settings },
];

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

function updatePushSupportState() {
  pushSupported.value = window.isSecureContext
    && 'Notification' in window
    && 'serviceWorker' in navigator
    && 'PushManager' in window;
  pushPermission.value = 'Notification' in window ? Notification.permission : 'unsupported';
}

function serviceWorkerPath() {
  return import.meta.env.PROD ? '/app/sw.js' : '/sw.js';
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

  const registration = await navigator.serviceWorker.register(serviceWorkerPath(), {
    scope: serviceWorkerScope(),
  });
  await navigator.serviceWorker.ready;

  return registration;
}

async function loadPushState() {
  updatePushSupportState();
  pushLoading.value = true;
  pushError.value = '';

  try {
    const [configData, subscriptionsData] = await Promise.all([
      api.pushConfig(),
      api.pushSubscriptions(),
    ]);
    pushConfig.value = configData;
    pushSubscriptions.value = subscriptionsData.items;
  } catch (caught) {
    pushConfig.value = null;
    pushSubscriptions.value = [];
    pushError.value = caught instanceof Error ? caught.message : 'Push status unavailable';
  } finally {
    pushLoading.value = false;
  }
}

async function loadAll() {
  loading.value = true;
  error.value = '';

  try {
    const [me, todayData, historyData, weeklyData, actions, drinks, containerData, tags] = await Promise.all([
      api.me(),
      api.today(),
      api.history(),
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
    error.value = caught instanceof Error ? caught.message : 'API unavailable';
  } finally {
    loading.value = false;
  }
}

async function refreshStats() {
  const [todayData, historyData, weeklyData] = await Promise.all([api.today(), api.history(), api.weekly()]);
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

  await runMutation(async () => {
    await api.logIntake({ quick_action_id: action.id });
    notice.value = `${action.label} logged`;
    await refreshStats();
  });
}

async function logCustom() {
  await runMutation(async () => {
    await api.logIntake({
      volume_ml: customVolume.value,
      drink_type_id: customDrinkTypeId.value,
      container_id: customContainerId.value,
      note: customNote.value || null,
    });
    customOpen.value = false;
    customNote.value = '';
    notice.value = `${customVolume.value} ml logged`;
    await refreshStats();
  });
}

async function undoLast() {
  if (!lastUndoable.value) return;

  await runMutation(async () => {
    await api.undo(lastUndoable.value!.id);
    notice.value = 'Last event undone';
    await refreshStats();
  });
}

async function saveProfile() {
  await runMutation(async () => {
    const response = await api.updateMe({
      display_name: profile.value.display_name,
      timezone: profile.value.timezone,
      daily_target_ml: Number(profile.value.daily_target_ml),
      preferred_unit: profile.value.preferred_unit,
      theme: profile.value.theme,
    });
    profile.value = response.profile;
    notice.value = 'Profile saved';
    await refreshStats();
  });
}

async function createNfcTag() {
  await runMutation(async () => {
    const payload = {
      ...nfcForm.value,
      quick_action_id: nfcForm.value.quick_action_id || null,
      volume_ml: nfcForm.value.quick_action_id ? null : nfcForm.value.volume_ml,
      custom_url: nfcForm.value.mode === 'custom_url_redirect' ? nfcForm.value.custom_url : null,
    };
    const response = await api.createNfcTag(payload);
    createdNfcUrl.value = response.item.short_url || '';
    nfcTags.value = (await api.nfcTags()).items;
    notice.value = 'NFC tag created';
  });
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
    await loadPushState();
    pushNotice.value = 'Push notifications enabled.';
  } catch (caught) {
    pushError.value = caught instanceof Error ? caught.message : 'Push subscription failed';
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

    const registration = await navigator.serviceWorker.getRegistration(serviceWorkerScope())
      ?? await navigator.serviceWorker.getRegistration();
    const browserSubscription = registration ? await registration.pushManager.getSubscription() : null;
    const endpoint = browserSubscription?.endpoint ?? null;
    const backendSubscription = pushSubscriptions.value.find((item) => item.endpoint === endpoint)
      ?? pushSubscriptions.value[0]
      ?? null;

    if (backendSubscription === null) {
      throw new Error('No backend push subscription found to remove.');
    }

    await api.deletePushSubscription(backendSubscription.id);

    if (browserSubscription !== null) {
      await browserSubscription.unsubscribe();
    }

    await loadPushState();
    pushNotice.value = 'Push notifications disabled.';
  } catch (caught) {
    pushError.value = caught instanceof Error ? caught.message : 'Push unsubscribe failed';
  } finally {
    pushLoading.value = false;
  }
}

async function runMutation(task: () => Promise<void>) {
  saving.value = true;
  error.value = '';
  notice.value = '';

  try {
    await task();
  } catch (caught) {
    error.value = caught instanceof Error ? caught.message : 'Request failed';
  } finally {
    saving.value = false;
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
});
</script>

<template>
  <div :class="{ dark: isDark }">
    <main class="min-h-screen bg-slate-50 pb-28 text-ink transition-colors dark:bg-slate-950 dark:text-slate-50">
      <div class="mx-auto w-full max-w-[480px] px-4 pb-6 pt-5">
        <header class="mb-5 flex items-center justify-between">
          <div>
            <p class="text-sm font-semibold uppercase tracking-normal text-water">ISMENOS</p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-normal">Today</h1>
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

        <div v-if="error" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
          {{ error }}
        </div>
        <div v-if="notice" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">
          {{ notice }}
        </div>

        <section v-show="activeTab === 'today'" class="space-y-5">
          <div class="rounded-lg border border-slate-200 bg-white p-5 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <ProgressRing :value="todayValue" :target="todayTarget" :percent="todayPercent" />
            <button
              class="tap mt-3 flex w-full items-center justify-center gap-2 rounded-lg bg-ink px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 dark:bg-water"
              type="button"
              :disabled="!lastUndoable || saving"
              @click="undoLast"
            >
              <Undo2 class="h-5 w-5" />
              Undo last event
            </button>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <button
              v-for="action in quickActions"
              :key="action.id"
              type="button"
              class="tap rounded-lg border border-slate-200 bg-white p-4 text-left shadow-calm transition active:scale-[0.99] dark:border-slate-800 dark:bg-slate-900"
              :disabled="saving"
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
            <div class="space-y-3">
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
                <input v-model="profile.display_name" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="text">
              </label>
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Daily target</span>
                <input v-model.number="profile.daily_target_ml" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="number" min="250" step="50">
              </label>
              <div class="grid grid-cols-2 gap-3">
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Unit</span>
                  <select v-model="profile.preferred_unit" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="ml">ml</option>
                    <option value="oz">oz</option>
                  </select>
                </label>
                <label class="block">
                  <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Theme</span>
                  <select v-model="profile.theme" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950">
                    <option value="system">System</option>
                    <option value="light">Light</option>
                    <option value="dark">Dark</option>
                  </select>
                </label>
              </div>
              <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Timezone</span>
                <input v-model="profile.timezone" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="text">
              </label>
              <button class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white" type="button" :disabled="saving" @click="saveProfile">
                <Save class="h-5 w-5" />
                Save
              </button>
              <a class="tap flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 font-bold dark:border-slate-700" href="/logout">
                Log out
              </a>
            </div>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-4 flex items-center gap-2 text-lg font-extrabold"><Bell class="h-5 w-5 text-water" /> Notifications</h2>
            <div class="space-y-3">
              <div v-if="pushError" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
                {{ pushError }}
              </div>
              <div v-if="pushNotice" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">
                {{ pushNotice }}
              </div>
              <div class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-3">
                <div class="rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <p class="text-xs font-semibold uppercase tracking-normal text-slate-500 dark:text-slate-400">Support</p>
                  <p class="mt-1 font-bold">{{ pushSupportLabel }}</p>
                </div>
                <div class="rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <p class="text-xs font-semibold uppercase tracking-normal text-slate-500 dark:text-slate-400">Permission</p>
                  <p class="mt-1 font-bold">{{ pushPermissionLabel }}</p>
                </div>
                <div class="rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <p class="text-xs font-semibold uppercase tracking-normal text-slate-500 dark:text-slate-400">Subscription</p>
                  <p class="mt-1 font-bold">{{ pushSubscriptionLabel }}</p>
                </div>
              </div>
              <p v-if="pushConfig && !pushConfigured" class="text-sm font-medium text-slate-500 dark:text-slate-400">
                Server push config missing or disabled. Subscribe will fail until VAPID config is set.
              </p>
              <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <button class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="button" :disabled="pushLoading" @click="subscribeToPush">
                  <Bell class="h-5 w-5" />
                  {{ pushLoading ? 'Working…' : 'Subscribe' }}
                </button>
                <button v-if="pushIsSubscribed" class="tap flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 font-bold dark:border-slate-700" type="button" :disabled="pushLoading" @click="unsubscribeFromPush">
                  <Undo2 class="h-5 w-5" />
                  Unsubscribe
                </button>
              </div>
              <p class="text-sm font-medium text-slate-500 dark:text-slate-400">
                Permission is requested only after you click Subscribe.
              </p>
            </div>
          </div>

          <div class="rounded-lg border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-4 flex items-center gap-2 text-lg font-extrabold"><Radio class="h-5 w-5 text-water" /> NFC</h2>
            <div class="space-y-3">
              <input v-model="nfcForm.label" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="text" aria-label="NFC label">
              <div class="grid grid-cols-2 gap-3">
                <select v-model="nfcForm.mode" class="tap rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" aria-label="NFC mode">
                  <option value="confirmation_page">Confirm</option>
                  <option value="silent_log">Silent</option>
                  <option value="dashboard_redirect">Dashboard</option>
                  <option value="custom_url_redirect">Custom URL</option>
                </select>
                <select v-model="nfcForm.action_type" class="tap rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" aria-label="NFC action">
                  <option value="log_intake">Log</option>
                  <option value="undo_last">Undo last</option>
                  <option value="custom_url">Custom URL</option>
                </select>
              </div>
              <select v-model.number="nfcForm.quick_action_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" aria-label="Quick action">
                <option :value="null">Direct volume</option>
                <option v-for="action in volumeQuickActions" :key="action.id" :value="action.id">{{ action.label }} · {{ action.volume_ml }} ml</option>
              </select>
              <input v-if="!nfcForm.quick_action_id" v-model.number="nfcForm.volume_ml" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="number" min="1" aria-label="NFC volume">
              <input v-if="nfcForm.mode === 'custom_url_redirect' || nfcForm.action_type === 'custom_url'" v-model="nfcForm.custom_url" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="url" aria-label="Custom URL">
              <button class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-ink px-4 font-bold text-white dark:bg-water" type="button" :disabled="saving" @click="createNfcTag">
                <Plus class="h-5 w-5" />
                Create NFC tag
              </button>
              <div v-if="createdNfcUrl" class="rounded-lg bg-slate-50 p-3 text-sm font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ createdNfcUrl }}</div>
              <div class="space-y-2">
                <div v-for="tag in nfcTags" :key="tag.id" class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
                  <div>
                    <p class="font-bold">{{ tag.label }}</p>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ tag.mode }} · {{ tag.action_type }}</p>
                  </div>
                  <span class="text-sm font-bold" :class="tag.is_enabled ? 'text-mint' : 'text-slate-500'">{{ tag.is_enabled ? 'On' : 'Off' }}</span>
                </div>
              </div>
            </div>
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
      </div>
    </main>

    <nav class="fixed inset-x-0 bottom-0 z-10 border-t border-slate-200 bg-white/95 px-3 pb-[calc(env(safe-area-inset-bottom)+10px)] pt-2 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95">
      <div class="mx-auto grid max-w-[480px] grid-cols-4 gap-1">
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

    <div v-if="customOpen" class="fixed inset-0 z-20 grid place-items-end bg-slate-950/50 p-3 sm:place-items-center">
      <div class="w-full max-w-[480px] rounded-lg bg-white p-4 shadow-calm dark:bg-slate-900">
        <h2 class="mb-4 text-lg font-extrabold">Custom</h2>
        <div class="space-y-3">
          <input v-model.number="customVolume" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="number" min="1" step="25" aria-label="Custom volume">
          <select v-model.number="customDrinkTypeId" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" aria-label="Drink type">
            <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
          </select>
          <select v-model.number="customContainerId" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" aria-label="Container">
            <option :value="null">No container</option>
            <option v-for="container in enabledContainers" :key="container.id" :value="container.id">{{ container.name }} · {{ container.capacity_ml }} ml</option>
          </select>
          <textarea v-model="customNote" class="min-h-24 w-full rounded-lg border border-slate-300 bg-white px-3 py-3 dark:border-slate-700 dark:bg-slate-950" aria-label="Note"></textarea>
          <div class="grid grid-cols-2 gap-3">
            <button class="tap rounded-lg border border-slate-300 font-bold dark:border-slate-700" type="button" @click="customOpen = false">Cancel</button>
            <button class="tap rounded-lg bg-water font-bold text-white" type="button" :disabled="saving" @click="logCustom">Log</button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="loading" class="fixed inset-x-0 top-0 h-1 overflow-hidden bg-slate-200 dark:bg-slate-800">
      <div class="h-full w-1/2 animate-pulse bg-water"></div>
    </div>
  </div>
</template>
