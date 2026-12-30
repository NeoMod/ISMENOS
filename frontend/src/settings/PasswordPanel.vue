<script setup lang="ts">
import { ref } from 'vue';
import { api, toApiError } from '../api';
import { errorDetail } from '../forms';
import { account, isPending, isSaving, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';

const form = ref({ current: '', next: '', repeat: '' });
const error = ref('');

async function save() {
  error.value = '';
  if (form.value.next !== form.value.repeat) {
    error.value = 'The new passwords do not match.';
    return;
  }

  const saved = await runMutation('change-password', async () => {
    await api.changePassword(form.value.current, form.value.next);
  }, {
    successMessage: 'Password changed. Other devices are signed out.',
    onError: (caught) => {
      if (toApiError(caught).kind === 'validation') {
        error.value = errorDetail(caught).includes('current_password') ? 'The current password is wrong.' : 'The new password needs at least 12 characters.';
      }
      return error.value !== '';
    },
  });

  if (saved) {
    form.value = { current: '', next: '', repeat: '' };
  }
}
</script>

<template>
  <SettingsCard title="Password" :description="`You sign in as ${account.login_name}.`">
    <form class="space-y-3" @submit.prevent="save">
      <input class="hidden" type="text" autocomplete="username" :value="account.login_name" readonly tabindex="-1" aria-hidden="true">
      <label v-for="field in ([['current', 'Current password', 'current-password'], ['next', 'New password', 'new-password'], ['repeat', 'Repeat new password', 'new-password']] as const)" :key="field[0]" class="block">
        <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">{{ field[1] }}</span>
        <input v-model="form[field[0]]" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="password" :autocomplete="field[2]" required :minlength="field[0] === 'current' ? undefined : 12" :disabled="isSaving">
      </label>
      <p v-if="error" class="text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ error }}</p>
      <button class="tap w-full rounded-lg border border-slate-300 px-4 font-bold disabled:opacity-50 dark:border-slate-700" type="submit" :disabled="isSaving">{{ isPending('change-password') ? 'Saving…' : 'Change password' }}</button>
    </form>
  </SettingsCard>
</template>
