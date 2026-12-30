<script setup lang="ts">
import { ref } from 'vue';
import { Pencil, Plus, Save, Trash2, X } from 'lucide-vue-next';
import { api, toApiError, type NotificationTarget } from '../api';
import { clearFieldErrors, errorDetail, pregMatch, setFieldError, type FieldErrors } from '../forms';
import { loadNotificationSettings, notificationTargets } from '../notifications';
import { isPending, isSaving, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';
import FillButton from '../components/FillButton.vue';
import SweepButton from '../components/SweepButton.vue';
import SwipeRow from '../components/SwipeRow.vue';
import HoldButton from '../components/HoldButton.vue';

const notificationTargetErrors = ref<FieldErrors>({});

const notificationTargetForm = ref({
  id: null as number | null,
  label: '',
  service_url: '',
  enabled: true,
});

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

const formOpen = ref(false);

function resetNotificationTargetForm() {
  formOpen.value = false;
  notificationTargetForm.value = {
    id: null,
    label: '',
    service_url: '',
    enabled: true,
  };
  clearFieldErrors(notificationTargetErrors);
}

function editNotificationTarget(target: NotificationTarget) {
  formOpen.value = true;
  notificationTargetForm.value = {
    id: target.id,
    label: target.label,
    service_url: target.service_url,
    enabled: target.enabled,
  };
  clearFieldErrors(notificationTargetErrors);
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
</script>

<template>
  <SettingsCard title="Apprise targets" description="Send notifications to other services." :split="formOpen">
    <template #actions>
      <SweepButton v-if="!formOpen" compact tone="accent" label="New target" :icon="Plus" :disabled="isSaving" @click="formOpen = true" />
    </template>
    <Transition name="form">
    <div v-if="formOpen">
    <p class="mb-3 text-sm font-medium text-slate-500 dark:text-slate-400">Apprise delivery requires <code>NOTIFICATIONS_ENABLED=true</code> on the server and a valid target URL.</p>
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
        <SweepButton type="submit" :icon="Save" :label="isPending(notificationTargetForm.id ? 'update-notification-target' : 'create-notification-target') ? 'Saving…' : (notificationTargetForm.id ? 'Save target' : 'Create target')" :disabled="isSaving" />
        <SweepButton tone="quiet" label="Cancel" :icon="X" :disabled="isSaving" @click="resetNotificationTargetForm" />
      </div>
    </form>
    </div>
    </Transition>
    <div class="row-list" :class="{ 'row-list-wide': !formOpen }">
      <p v-if="notificationTargets.length" class="touch-only text-xs font-semibold text-slate-500 dark:text-slate-400">Swipe a row left to delete it.</p>
      <div v-if="notificationTargets.length === 0" class="rounded-lg bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        No Apprise targets yet.
      </div>
      <SwipeRow v-for="target in notificationTargets" :key="target.id" :remove="() => deleteNotificationTarget(target)" :disabled="isSaving">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="font-bold">{{ target.label }}</p>
            <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ target.service_url }}</p>
            <p class="mt-1 text-xs font-semibold" :class="target.enabled ? 'text-water' : 'text-slate-500 dark:text-slate-400'">{{ target.enabled ? 'Enabled' : 'Disabled' }}</p>
          </div>
          <div class="flex items-center gap-2">
            <FillButton :label="`Edit ${target.label}`" tip="Edit" :disabled="isSaving" @click="editNotificationTarget(target)"><Pencil class="h-5 w-5" aria-hidden="true" /></FillButton>
            <HoldButton icon class="mouse-only" :label="`Delete ${target.label}`" :disabled="isSaving" @confirm="deleteNotificationTarget(target)"><Trash2 class="h-5 w-5" aria-hidden="true" /></HoldButton>
          </div>
        </div>
      </SwipeRow>
    </div>
  </SettingsCard>
</template>
