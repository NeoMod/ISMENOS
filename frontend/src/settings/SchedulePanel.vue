<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import { AlarmClock, ClipboardList, Pencil, Repeat, Save, Send, Trash2, X } from 'lucide-vue-next';
import { api, toApiError, type NotificationRule } from '../api';
import { formatSentAt } from '../format';
import { errorDetail } from '../forms';
import { goTo } from '../nav';
import { enabledNotificationTargets, loadNotificationSettings, notificationRules, notificationTargets } from '../notifications';
import { isPending, isSaving, profile, runMutation, showToast } from '../store';
import HoldButton from '../components/HoldButton.vue';
import AccordionField from '../components/AccordionField.vue';
import CarouselSelect from '../components/CarouselSelect.vue';
import FillButton from '../components/FillButton.vue';
import SweepButton from '../components/SweepButton.vue';
import SwipeRow from '../components/SwipeRow.vue';
import TimeField from '../components/TimeField.vue';
import TimezoneField from '../components/TimezoneField.vue';
import ToggleSwitch from '../components/ToggleSwitch.vue';
import { pushDeviceIsSubscribed, waitForPush } from '../push';
import SettingsCard from './SettingsCard.vue';
import QuietHoursField from './QuietHoursField.vue';

const KINDS = [
  { value: 'behind_goal' as const, label: 'Reminders', hint: 'Only when you fall behind and have not logged a drink for a while.', icon: AlarmClock },
  { value: 'daily_summary' as const, label: 'Daily summary', hint: 'Your total for the day, once, at the time you choose.', icon: ClipboardList },
];
const INTERVALS = [30, 60, 90, 120, 180, 240];
const PROBLEMS: Record<string, string> = {
  no_devices: 'No device is subscribed yet, so nothing can be sent.',
  push_not_configured: 'Browser notifications are not set up on this server.',
  apprise_disabled: 'Apprise is turned off on this server.',
  target_disabled: 'The Apprise target is turned off or deleted.',
  delivery_failed: 'The message could not be delivered. The reason is in the server log.',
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
type Field = 'start' | 'end' | 'interval' | 'timezone';
const openField = ref<Field | ''>('');
const formElement = ref<HTMLFormElement | null>(null);
const isReminder = computed(() => form.value.type === 'behind_goal');
const intervals = computed(() => [...new Set([...INTERVALS, form.value.interval_minutes])].sort((left, right) => left - right));

// Devices and targets change on the neighbouring pages, and both decide whether a rule can be delivered.
onMounted(loadNotificationSettings);

function toggleField(field: Field) {
  openField.value = openField.value === field ? '' : field;
}

/** Minutes from one clock time to another, going past midnight when needed. */
function minutesBetween(from: string, to: string) {
  const minutes = (time: string) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
  return (minutes(to) - minutes(from) + 1440) % 1440;
}

function silencedByQuietHours(rule: NotificationRule) {
  const { quiet_start: start, quiet_end: end } = profile.value;
  return rule.type === 'behind_goal' && Boolean(start && end && rule.end_time)
    && minutesBetween(start!, rule.send_time) + minutesBetween(rule.send_time, rule.end_time!) < minutesBetween(start!, end!);
}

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
    ? `At most every ${intervalLabel(rule.interval_minutes ?? 120)}, ${start} to ${rule.end_time?.slice(0, 5)}${rule.end_time! < rule.send_time ? ' the next day' : ''}`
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
  openField.value = '';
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
  openField.value = '';
  nextTick(() => {
    formElement.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    formElement.value?.querySelector<HTMLElement>('[aria-expanded]')?.focus({ preventScroll: true });
  });
}

function explain(caught: unknown): boolean {
  if (toApiError(caught).kind !== 'validation') return false;
  const detail = errorDetail(caught);
  if (detail.includes('end_time')) formError.value = 'Choose two different times.';
  else if (detail.includes('send_time')) formError.value = 'Enter a valid time.';
  else if (detail.includes('timezone')) formError.value = 'Enter a valid timezone, for example Europe/Rome, or leave it blank.';
  else if (detail.includes('target_id')) formError.value = 'That Apprise target is turned off. Choose another one.';
  return formError.value !== '';
}

async function save() {
  formError.value = '';
  if (isReminder.value && form.value.end_time === form.value.send_time) {
    formError.value = 'Choose two different times.';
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

const ARRIVAL_MS = 20000;

async function sendTest(rule: NotificationRule) {
  const watch = !rule.target_id && pushDeviceIsSubscribed.value;
  // Listen before sending: the message can arrive before the server has answered.
  const arrival = watch ? waitForPush('test', ARRIVAL_MS) : null;
  let accepted = false;

  await runMutation(`test-rule-${rule.id}`, async () => {
    const { problem, failed } = await api.testNotificationRule(rule.id);
    accepted = !problem;
    if (problem) showToast(problem === 'delivery_failed' ? 'error' : 'warning', PROBLEMS[problem]);
    else if (failed) showToast('warning', `${failed === 1 ? 'One device' : `${failed} devices`} could not be reached. The reason is in the server log.`);
    else if (rule.target_id) showToast('success', `Test sent to ${destinationLabel(rule)}.`);
    else if (!watch) showToast('warning', 'Test sent to your other devices only. This browser is not subscribed: turn it on under Devices.', 8000);
  });

  if (!arrival || !accepted) return;
  if (await arrival) showToast('success', 'The test arrived on this device. If you saw nothing, your system is hiding notifications from this browser.', 8000);
  else showToast('warning', `The test was sent but has not arrived in this browser. ${'brave' in navigator ? 'In Brave, turn on "Use Google services for push messaging" in the privacy settings, then restart it.' : 'It can be late if the browser was asleep.'}`, 10000);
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
  <SettingsCard title="Schedule" description="Reminders and summaries, each with its own time and destination." split>
    <form ref="formElement" class="space-y-3" @submit.prevent="save">
      <h3 class="font-extrabold">{{ form.id ? 'Edit notification' : 'Add a notification' }}</h3>
      <CarouselSelect :model-value="form.type" :options="KINDS" :disabled="isSaving" label="Notification type" @update:model-value="selectKind($event)" />
      <TimeField v-model="form.send_time" :label="isReminder ? 'From' : 'Send at'" :open="openField === 'start'" :disabled="isSaving" @toggle="toggleField('start')" />
      <template v-if="isReminder">
        <TimeField v-model="form.end_time" label="Until" :open="openField === 'end'" :disabled="isSaving" @toggle="toggleField('end')" />
        <AccordionField label="At most every" :value="intervalLabel(form.interval_minutes)" :icon="Repeat" :open="openField === 'interval'" :disabled="isSaving" @toggle="toggleField('interval')">
          <div class="grid grid-cols-3 gap-1">
            <button v-for="minutes in intervals" :key="minutes" class="chip" type="button" :aria-pressed="minutes === form.interval_minutes" @click="form.interval_minutes = minutes">{{ intervalLabel(minutes) }}</button>
          </div>
        </AccordionField>
        <p class="text-sm font-medium text-slate-500 dark:text-slate-400">
          Your target is spread evenly between these times.
          <template v-if="form.end_time < form.send_time">This runs past midnight, so only drinks since {{ form.send_time }} count.</template>
        </p>
      </template>
      <TimezoneField v-model="form.timezone" :inherited="profile.timezone" :open="openField === 'timezone'" :disabled="isSaving" @toggle="toggleField('timezone')" />
      <label class="block">
        <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Send to</span>
        <select v-model="form.target_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving">
          <option :value="null">My devices (browser)</option>
          <option v-for="target in enabledNotificationTargets" :key="target.id" :value="target.id">{{ target.label }} (Apprise)</option>
        </select>
      </label>
      <QuietHoursField v-if="isReminder" />
      <p v-if="formError" class="text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ formError }}</p>
      <div class="flex gap-3">
        <SweepButton class="flex-1" type="submit" :icon="Save" :label="isPending('save-rule') ? 'Saving…' : form.id ? 'Save' : 'Add notification'" :disabled="isSaving" />
        <SweepButton v-if="form.id" class="flex-1" tone="quiet" label="Cancel" :icon="X" :disabled="isSaving" @click="reset" />
      </div>
    </form>

    <div class="row-list">
      <h3 class="font-extrabold">Your notifications</h3>
      <p v-if="!notificationRules.length" class="rounded-xl bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">None yet.</p>
      <p v-else class="touch-only text-xs font-semibold text-slate-500 dark:text-slate-400">Swipe a row left to delete it.</p>
      <SwipeRow v-for="rule in notificationRules" :key="rule.id" :remove="() => remove(rule)" :disabled="isSaving">
        <div class="flex items-center gap-3">
          <div class="flex min-w-0 flex-1 items-center gap-3 transition" :class="{ 'opacity-50 grayscale': !rule.enabled }">
            <component :is="rule.type === 'behind_goal' ? AlarmClock : ClipboardList" class="h-6 w-6 shrink-0 text-water" aria-hidden="true" />
            <p class="font-bold">{{ kindLabel(rule) }}</p>
          </div>
          <ToggleSwitch :on="rule.enabled" :label="`${kindLabel(rule)} to ${destinationLabel(rule)} enabled`" :disabled="isSaving" @toggle="toggle(rule)" />
        </div>
        <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 pl-9 text-sm transition" :class="{ 'opacity-50 grayscale': !rule.enabled }">
          <dt class="text-slate-500 dark:text-slate-400">When</dt><dd class="font-semibold">{{ scheduleLabel(rule) }}<template v-if="rule.timezone"> ({{ rule.timezone }})</template></dd>
          <dt class="text-slate-500 dark:text-slate-400">To</dt><dd class="truncate font-semibold first-letter:uppercase">{{ destinationLabel(rule) }}</dd>
          <dt class="text-slate-500 dark:text-slate-400">Last sent</dt><dd class="font-semibold">{{ formatSentAt(rule.last_sent_at) }}</dd>
        </dl>
        <p v-if="rule.enabled && (rule.problem || rule.last_failed_at)" class="mt-2 pl-9 text-sm font-semibold text-amber-800 dark:text-amber-200">
          {{ rule.problem ? PROBLEMS[rule.problem] : `Delivery failed ${formatSentAt(rule.last_failed_at)}. Trying again every 15 minutes.` }}
          <button v-if="rule.problem === 'no_devices'" class="text-sm font-bold underline" type="button" @click="goTo('settings', 'notifications/devices')">Set up this device</button>
        </p>
        <p v-if="rule.enabled && silencedByQuietHours(rule)" class="mt-2 pl-9 text-sm font-semibold text-amber-800 dark:text-amber-200">Your quiet hours cover this whole time, so nothing is sent.</p>
        <div class="mt-2 flex justify-end gap-2">
          <FillButton :label="`Send test: ${kindLabel(rule)} to ${destinationLabel(rule)}`" :tip="isPending(`test-rule-${rule.id}`) ? 'Sending…' : 'Send test'" :disabled="isSaving" @click="sendTest(rule)"><Send class="h-5 w-5" aria-hidden="true" /></FillButton>
          <FillButton :label="`Edit ${kindLabel(rule)} to ${destinationLabel(rule)}`" tip="Edit" :disabled="isSaving" @click="edit(rule)"><Pencil class="h-5 w-5" aria-hidden="true" /></FillButton>
          <HoldButton icon class="mouse-only" :label="`Delete ${kindLabel(rule)} to ${destinationLabel(rule)}`" :disabled="isSaving" @confirm="remove(rule)"><Trash2 class="h-5 w-5" aria-hidden="true" /></HoldButton>
        </div>
      </SwipeRow>
    </div>
  </SettingsCard>
</template>
