<script setup lang="ts">
import { ref } from 'vue';
import { Save } from 'lucide-vue-next';
import { api, toApiError } from '../api';
import { clearFieldErrors, errorDetail, setFieldError, type FieldErrors } from '../forms';
import { isPending, isSaving, profile, refreshStats, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';

const profileErrors = ref<FieldErrors>({});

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
</script>

<template>
  <SettingsCard title="Profile" description="Your name, daily target and appearance.">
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
  </SettingsCard>
</template>
