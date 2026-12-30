<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { KeyRound, UserPlus } from 'lucide-vue-next';
import { api, toApiError, type UserAccount } from '../api';
import { errorDetail, errorMessage } from '../forms';
import { isPending, isSaving, runMutation } from '../store';
import ToggleSwitch from '../components/ToggleSwitch.vue';
import SettingsCard from './SettingsCard.vue';

const MIN_PASSWORD_LENGTH = 12;

const people = ref<UserAccount[]>([]);
const loadError = ref('');
const form = ref({ display_name: '', login_name: '', password: '' });
const formError = ref('');
const resetId = ref<number | null>(null);
const resetPassword = ref('');
const resetError = ref('');

async function load() {
  people.value = (await api.users()).items;
}

onMounted(() => load().catch((caught) => {
  loadError.value = errorMessage(caught);
}));

function validationMessage(caught: unknown): string {
  if (toApiError(caught).kind !== 'validation') {
    return '';
  }

  const detail = errorDetail(caught);
  if (detail.includes('taken')) return 'That login name is already taken.';
  if (detail.includes('login_name')) return 'Use 2 to 64 letters, digits, or . _ @ - for the login name.';
  if (detail.includes('password')) return `The password needs at least ${MIN_PASSWORD_LENGTH} characters.`;
  return '';
}

async function addPerson() {
  formError.value = '';
  const name = form.value.display_name.trim() || form.value.login_name.trim();
  const added = await runMutation('create-user', async () => {
    await api.createUser(form.value);
    await load();
  }, {
    successMessage: `${name} can now sign in.`,
    onError: (caught) => (formError.value = validationMessage(caught)) !== '',
  });

  if (added) {
    form.value = { display_name: '', login_name: '', password: '' };
  }
}

async function toggle(person: UserAccount) {
  if (person.is_enabled && !window.confirm(`Turn off ${person.display_name}? They are signed out, and their NFC tags and summaries stop. Their drinks are kept.`)) {
    return;
  }

  await runMutation('update-user', async () => {
    await api.updateUser(person.id, { is_enabled: !person.is_enabled });
    await load();
  }, { successMessage: `${person.display_name} turned ${person.is_enabled ? 'off' : 'on'}.` });
}

function openReset(person: UserAccount) {
  resetId.value = resetId.value === person.id ? null : person.id;
  resetPassword.value = '';
  resetError.value = '';
}

async function saveReset(person: UserAccount) {
  resetError.value = '';
  const saved = await runMutation('reset-user', async () => {
    await api.updateUser(person.id, { password: resetPassword.value });
  }, {
    successMessage: `New password set. ${person.display_name} is signed out everywhere.`,
    onError: (caught) => (resetError.value = validationMessage(caught)) !== '',
  });

  if (saved) {
    resetId.value = null;
    resetPassword.value = '';
  }
}
</script>

<template>
  <SettingsCard title="People" description="Everyone has their own drinks, targets and tags. You cannot see theirs, and they cannot see yours.">
    <p v-if="loadError" class="mb-4 text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ loadError }}</p>
    <ul class="space-y-2">
      <li v-for="person in people" :key="person.id" class="rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
        <div class="flex items-center justify-between gap-3">
          <div class="min-w-0 transition" :class="{ 'opacity-50 grayscale': !person.is_enabled }">
            <p class="truncate font-bold">{{ person.display_name }}</p>
            <p class="truncate text-sm font-medium text-slate-500 dark:text-slate-400">{{ person.login_name }} · {{ person.is_admin ? 'Admin (you)' : person.is_enabled ? 'On' : 'Off' }}</p>
          </div>
          <div v-if="!person.is_admin" class="flex shrink-0 items-center gap-2">
            <button class="tap inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-bold dark:border-slate-700" type="button" :aria-expanded="resetId === person.id" :aria-label="`Reset password for ${person.display_name}`" :disabled="isSaving" @click="openReset(person)">
              <KeyRound class="h-4 w-4" aria-hidden="true" />
              <span class="hidden sm:inline">Reset password</span>
            </button>
            <ToggleSwitch :on="person.is_enabled" :label="`${person.display_name} enabled`" :disabled="isSaving" @toggle="toggle(person)" />
          </div>
        </div>
        <form v-if="resetId === person.id" class="mt-3 space-y-3" @submit.prevent="saveReset(person)">
          <label class="block">
            <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">New password for {{ person.display_name }}</span>
            <input v-model="resetPassword" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="password" autocomplete="new-password" required :minlength="MIN_PASSWORD_LENGTH" :disabled="isSaving">
          </label>
          <p v-if="resetError" class="text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ resetError }}</p>
          <button class="tap w-full rounded-lg bg-water px-4 font-bold text-white disabled:opacity-50" type="submit" :disabled="isSaving">{{ isPending('reset-user') ? 'Saving…' : 'Set password' }}</button>
        </form>
      </li>
    </ul>

    <form class="mt-6 space-y-3" @submit.prevent="addPerson">
      <h3 class="font-extrabold">Add a person</h3>
      <div class="grid gap-3 sm:grid-cols-2">
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
          <input v-model="form.display_name" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="text" autocomplete="off" maxlength="120" :disabled="isSaving">
        </label>
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Login name</span>
          <input v-model="form.login_name" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" required maxlength="64" :disabled="isSaving">
        </label>
      </div>
      <label class="block">
        <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">First password</span>
        <input v-model="form.password" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" type="password" autocomplete="new-password" required :minlength="MIN_PASSWORD_LENGTH" :disabled="isSaving">
        <span class="mt-1 block text-sm font-medium text-slate-500 dark:text-slate-400">At least {{ MIN_PASSWORD_LENGTH }} characters. Ask them to change it in Profile, so only they know it.</span>
      </label>
      <p v-if="formError" class="text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">{{ formError }}</p>
      <button class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white disabled:opacity-50" type="submit" :disabled="isSaving">
        <UserPlus class="h-5 w-5" aria-hidden="true" />
        {{ isPending('create-user') ? 'Adding…' : 'Add person' }}
      </button>
    </form>
  </SettingsCard>
</template>
