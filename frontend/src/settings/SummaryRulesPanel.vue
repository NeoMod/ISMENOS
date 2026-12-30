<script setup lang="ts">
import { ref } from 'vue';
import { Save, Trash2 } from 'lucide-vue-next';
import { api, toApiError, type NotificationRule } from '../api';
import { formatSentAt } from '../format';
import { clearFieldErrors, errorDetail, pregMatch, setFieldError, type FieldErrors } from '../forms';
import { enabledNotificationTargets, loadNotificationSettings, notificationRules, notificationTargets } from '../notifications';
import { isPending, isSaving, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';
import HoldButton from '../components/HoldButton.vue';

type RuleDelivery = 'push' | 'apprise';
const notificationRuleErrors = ref<FieldErrors>({});

const notificationRuleForm = ref({
  id: null as number | null,
  enabled: true,
  delivery: 'push' as RuleDelivery,
  target_id: null as number | null,
  send_time: '21:00',
  timezone: '',
});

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
</script>

<template>
  <SettingsCard title="Daily summary" description="When and where your daily summary is sent.">
    <template #actions>
      <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetNotificationRuleForm">New rule</button>
    </template>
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
            <HoldButton class="tap flex items-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" :disabled="isSaving" @confirm="deleteNotificationRule(rule)" label="Delete daily summary rule"><Trash2 class="h-4 w-4" /> Delete</HoldButton>
          </div>
        </div>
      </div>
    </div>
  </SettingsCard>
</template>
