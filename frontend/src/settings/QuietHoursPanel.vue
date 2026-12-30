<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { api } from '../api';
import { isPending, isSaving, profile, runMutation } from '../store';
import TimeField from '../components/TimeField.vue';
import ToggleSwitch from '../components/ToggleSwitch.vue';
import SettingsCard from './SettingsCard.vue';

const DEFAULTS = { start: '22:00', end: '07:00' };
const isOn = computed(() => Boolean(profile.value.quiet_start && profile.value.quiet_end));
const saved = computed(() => ({
  start: profile.value.quiet_start?.slice(0, 5) ?? DEFAULTS.start,
  end: profile.value.quiet_end?.slice(0, 5) ?? DEFAULTS.end,
}));
const form = ref({ ...saved.value });
const openField = ref<'start' | 'end' | ''>('');
const changed = computed(() => form.value.start !== saved.value.start || form.value.end !== saved.value.end);

watch(saved, (value) => {
  form.value = { ...value };
});

const toggleField = (field: 'start' | 'end') => {
  openField.value = openField.value === field ? '' : field;
};

async function save(times: { start: string; end: string } | null) {
  const done = await runMutation('save-quiet-hours', async () => {
    const response = await api.updateMe({ quiet_start: times?.start ?? null, quiet_end: times?.end ?? null });
    // Only these two: the profile form may hold edits that are not saved yet.
    profile.value = { ...profile.value, quiet_start: response.profile.quiet_start, quiet_end: response.profile.quiet_end };
  }, { successMessage: times ? `Quiet from ${times.start} to ${times.end}.` : 'Quiet hours turned off.' });

  if (done) openField.value = '';
}
</script>

<template>
  <SettingsCard title="Quiet hours" description="No reminders during these hours. A daily summary still arrives at the time you chose.">
    <template #actions>
      <ToggleSwitch :on="isOn" label="Quiet hours enabled" :disabled="isSaving" @toggle="save(isOn ? null : form)" />
    </template>
    <div v-if="isOn" class="space-y-3">
      <TimeField v-model="form.start" label="Quiet from" :open="openField === 'start'" :disabled="isSaving" @toggle="toggleField('start')" />
      <TimeField v-model="form.end" label="Quiet until" :open="openField === 'end'" :disabled="isSaving" @toggle="toggleField('end')" />
      <p v-if="form.start === form.end" class="text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">Choose two different times.</p>
      <button v-if="changed" class="tap w-full rounded-lg bg-water px-4 font-bold text-white disabled:opacity-50" type="button" :disabled="isSaving || form.start === form.end" @click="save(form)">{{ isPending('save-quiet-hours') ? 'Saving…' : 'Save quiet hours' }}</button>
    </div>
  </SettingsCard>
</template>
