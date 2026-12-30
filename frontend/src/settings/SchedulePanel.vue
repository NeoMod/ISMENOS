<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { AlarmClock, ClipboardList, Pencil, Save, Send, Trash2 } from 'lucide-vue-next';
import { api, toApiError, type NotificationRule } from '../api';
import { focusField } from '../dom';
import { formatSentAt } from '../format';
import { errorDetail } from '../forms';
import { goTo } from '../nav';
import { enabledNotificationTargets, loadNotificationSettings, notificationRules, notificationTargets } from '../notifications';
import { isPending, isSaving, runMutation, showToast } from '../store';
import HoldButton from '../components/HoldButton.vue';
import SegmentedControl from '../components/SegmentedControl.vue';
import ToggleSwitch from '../components/ToggleSwitch.vue';
import SettingsCard from './SettingsCard.vue';

const KINDS = [
  { value: 'behind_goal' as const, label: 'Reminders' },
  { value: 'daily_summary' as const, label: 'Daily summary' },
];
const INTERVALS = [30, 60, 90, 120, 180, 240];
const PROBLEMS: Record<string, string> = {
  no_devices: 'No device is subscribed yet, so nothing can be sent.',
  push_not_configured: 'Browser notifications are not set up on this server.',
  apprise_disabled: 'Apprise is turned off on this server.',
  target_disabled: 'The Apprise target is turned off or deleted.',
  delivery_failed: 'The message could not be delivered. Check the device or target.',
};

const emptyForm = () => ({
  id: null as number | null,
  type: 'behind_goal' as NotificationRule['type'],
  target_id: null as number | null,
  send_time: '08:00',
  end_time: '21:00',
  interval_minutes: 120,
  timezone: '',
});

const form = ref(emptyForm());
const formError = ref('');
const timeInput = ref<HTMLInputElement | null>(null);
const isReminder = computed(() => form.value.type === 'behind_goal');
const intervals = computed(() => [...new Set([...INTERVALS, form.value.interval_minutes])].sort((left, right) => left - right));

// Devices and targets change on the neighbouring pages, and both decide whether a rule can be delivered.
onMounted(loadNotificationSettings);

function intervalLabel(minutes: number) {
  if (minutes % 60 !== 0) return minutes < 60 ? `${minutes} minutes` : `${minutes / 60} hours`;
  return minutes === 60 ? 'hour' : `${minutes / 60} hours`;
}

function kindLabel(rule: NotificationRule) {
  return rule.type === 'behind_goal' ? 'Reminders' : 'Daily summary';
}

function scheduleLabel(rule: NotificationRule) {
  const start = rule.send_time.slice(0, 5);
  return rule.type === 'behind_goal'
    ? `At most every ${intervalLabel(rule.interval_minutes ?? 120)}, ${start} to ${rule.end_time?.slice(0, 5)}`
    : `Every day at ${start}`;
}

function destinationLabel(rule: NotificationRule) {
  if (rule.target_id === null) return 'my devices';
  return notificationTargets.value.find((item) => item.id === rule.target_id)?.label ?? 'Apprise target';
}

function selectKind(type: NotificationRule['type']) {
  // Swap the suggested time with the kind, but keep one the user picked.
  const suggested = { behind_goal: '08:00', daily_summary: '21:00' };
  if (form.value.send_time === suggested[form.value.type]) {
    form.value.send_time = suggested[type];
  }
  form.value.type = type;
  formError.value = '';
}

function reset() {
  form.value = emptyForm();
  formError.value = '';
}

function edit(rule: NotificationRule) {
  form.value = {
    id: rule.id,
    type: rule.type,
    target_id: rule.target_id,
    send_time: rule.send_time.slice(0, 5),
    end_time: rule.end_time?.slice(0, 5) ?? '21:00',
    interval_minutes: rule.interval_minutes ?? 120,
    timezone: rule.timezone ?? '',
  };
  formError.value = '';
  focusField(timeInput);
}

function explain(caught: unknown): boolean {
  if (toApiError(caught).kind !== 'validation') return false;
  const detail = errorDetail(caught);
  if (detail.includes('end_time')) formError.value = 'The end time must be after the start time.';
  else if (detail.includes('send_time')) formError.value = 'Enter a valid time.';
  else if (detail.includes('timezone')) formError.value = 'Enter a valid timezone, for example Europe/Rome, or leave it blank.';
  else if (detail.includes('target_id')) formError.value = 'That Apprise target is turned off. Choose another one.';
  return formError.value !== '';
}

async function save() {
  formError.value = '';
  if (isReminder.value && form.value.end_time <= form.value.send_time) {
    formError.value = 'The end time must be after the start time.';
    return;
  }

  const { id, end_time, interval_minutes, ...shared } = form.value;
  const payload = {
    ...shared,
    timezone: shared.timezone.trim() || null,
    ...(isReminder.value ? { end_time, interval_minutes } : {}),
  };
  const saved = await runMutation('save-rule', async () => {
    await (id ? api.updateNotificationRule(id, payload) : api.createNotificationRule({ ...payload, enabled: true }));
    await loadNotificationSettings();
  }, { successMessage: id ? 'Notification saved.' : 'Notification added.', onError: explain });

  if (saved) reset();
}

async function toggle(rule: NotificationRule) {
  await runMutation('toggle-rule', async () => {
    await api.updateNotificationRule(rule.id, { enabled: !rule.enabled });
    await loadNotificationSettings();
  }, { successMessage: `${kindLabel(rule)} turned ${rule.enabled ? 'off' : 'on'}.` });
}

async function sendTest(rule: NotificationRule) {
  await runMutation(`test-rule-${rule.id}`, async () => {
    const { problem } = await api.testNotificationRule(rule.id);
    showToast(problem ? 'error' : 'success', problem ? PROBLEMS[problem] : `Test sent to ${destinationLabel(rule)}.`);
  });
}

async function remove(rule: NotificationRule) {
  const removed = await runMutation('delete-rule', async () => {
    await api.deleteNotificationRule(rule.id);
    await loadNotificationSettings();
  }, { successMessage: 'Notification deleted.' });

  if (removed && form.value.id === rule.id) reset();
}
</script>

<template>
  <SettingsCard title="Schedule" description="Reminders come only when you fall behind your target and have not logged a drink for a while.">
    <ul v-if="notificationRules.length" class="mb-6 space-y-2">
      <li v-for="rule in notificationRules" :key="rule.id" class="rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
        <div class="flex items-start justify-between gap-3">
          <div class="flex min-w-0 gap-3 transition" :class="{ 'opacity-50 grayscale': !rule.enabled }">
            <component :is="rule.type === 'behind_goal' ? AlarmClock : ClipboardList" class="mt-0.5 h-6 w-6 shrink-0 text-water" aria-hidden="true" />
            <div class="min-w-0">
              <p class="font-bold">{{ kindLabel(rule) }}</p>
              <p class="text-sm text-slate-500 dark:text-slate-400">{{ scheduleLabel(rule) }}<template v-if="rule.timezone"> ({{ rule.timezone }})</template></p>
              <p class="truncate text-sm text-slate-500 dark:text-slate-400">To {{ destinationLabel(rule) }}</p>
              <p class="text-sm text-slate-500 dark:text-slate-400">Last sent: {{ formatSentAt(rule.last_sent_at) }}</p>
            </div>
          </div>
          <ToggleSwitch :on="rule.enabled" :label="`${kindLabel(rule)} to ${destinationLabel(rule)} enabled`" :disabled="isSaving" @toggle="toggle(rule)" />
        </div>
        <p v-if="rule.enabled && (rule.problem || rule.last_failed_at)" class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-200">
          {{ rule.problem ? PROBLEMS[rule.problem] : `Delivery failed ${formatSentAt(rule.last_failed_at)}. Trying again every 15 minutes.` }}
          <button v-if="rule.problem === 'no_devices'" class="text-sm font-bold underline" type="button" @click="goTo('settings', 'notifications/devices')">Set up this device</button>
        </p>
        <div class="mt-3 flex flex-wrap gap-2">
          <button class="tap flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="sendTest(rule)"><Send class="h-4 w-4" aria-hidden="true" /> {{ isPending(`test-rule-${rule.id}`) ? 'Sending…' : 'Send test' }}</button>
          <button class="tap flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="edit(rule)"><Pencil class="h-4 w-4" aria-hidden="true" /> Edit</button>
          <HoldButton class="tap flex items-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" :disabled="isSaving" :label="`Delete ${kindLabel(rule)} to ${destinationLabel(rule)}`" @confirm="remove(rule)"><Trash2 class="h-4 w-4" /> Delete</HoldButton>
        </div>
      </li>
    </ul>

    <form class="space-y-3" @submit.prevent="save">
      <h3 class="font-extrabold">{{ form.id ? 'Edit notification' : 'Add a notification' }}</h3>
      <SegmentedControl :model-value="form.type" :options="KINDS" :disabled="isSaving" label="Notification type" @update:model-value="selectKind($event)" />
      <div class="grid gap-3" :class="isReminder ? 'grid-cols-2 sm:grid-cols-3' : ''">
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ isReminder ? 'From' : 'Send at' }}</span>
          <input ref="timeInput" v-model="form.send_time" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="time" required :disabled="isSaving">
        </label>
        <template v-if="isReminder">
          <label class="block">
            <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Until</span>
            <input v-model="form.end_time" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="time" required :disabled="isSaving">
          </label>
          <label class="col-span-2 block sm:col-span-1">
            <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">At most every</span>
            <select v-model="form.interval_minutes" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving">
              <option v-for="minutes in intervals" :key="minutes" :value="minutes">{{ intervalLabel(minutes) }}</option>
            </select>
          </label>
        </template>
      </div>
      <p v-if="isReminder" class="text-sm font-medium text-slate-500 dark:text-slate-400">Your target is spread evenly between these times. Outside them it stays quiet.</p>
      <div class="grid gap-3 sm:grid-cols-2">
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Send to</span>
          <select v-model="form.target_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving">
            <option :value="null">My devices (browser)</option>
            <option v-for="target in enabledNotificationTargets" :key="target.id" :value="target.id">{{ target.label }} (Apprise)</option>
          </select>
        </label>
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Timezone (optional)</span>
          <input v-model="form.timezone" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="text" placeholder="Same as your profile" :disabled="isSaving">
        </label>
      </div>
      <p v-if="formError" class="text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ formError }}</p>
      <div class="flex gap-3">
        <button class="tap flex flex-1 items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white disabled:opacity-50" type="submit" :disabled="isSaving">
          <Save class="h-5 w-5" aria-hidden="true" />
          {{ isPending('save-rule') ? 'Saving…' : form.id ? 'Save' : 'Add notification' }}
        </button>
        <button v-if="form.id" class="tap rounded-lg border border-slate-300 px-4 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="reset">Cancel</button>
      </div>
    </form>
  </SettingsCard>
</template>
