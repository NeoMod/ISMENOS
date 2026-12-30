<script setup lang="ts">
import { computed, ref } from 'vue';
import { Bell, BellOff, Moon, X } from 'lucide-vue-next';
import { api } from '../api';
import { isPending, isSaving, profile, runMutation } from '../store';
import TimeField from '../components/TimeField.vue';
import BaseDialog from '../components/BaseDialog.vue';
import SweepButton from '../components/SweepButton.vue';

const DEFAULTS = { start: '22:00', end: '07:00' };
const isOn = computed(() => Boolean(profile.value.quiet_start && profile.value.quiet_end));
const saved = computed(() => ({
  start: profile.value.quiet_start?.slice(0, 5) ?? DEFAULTS.start,
  end: profile.value.quiet_end?.slice(0, 5) ?? DEFAULTS.end,
}));
const form = ref({ ...saved.value });
const openField = ref<'start' | 'end' | ''>('');
const dialogOpen = ref(false);
// Counts up so the bell swings again on every tap.
const rings = ref(0);

const toggleField = (field: 'start' | 'end') => {
  openField.value = openField.value === field ? '' : field;
};

async function save(times: { start: string; end: string } | null) {
  const done = await runMutation('save-quiet-hours', async () => {
    const response = await api.updateMe({ quiet_start: times?.start ?? null, quiet_end: times?.end ?? null });
    // Only these two: the profile form may hold edits that are not saved yet.
    profile.value = { ...profile.value, quiet_start: response.profile.quiet_start, quiet_end: response.profile.quiet_end };
  }, { successMessage: times ? `Quiet from ${times.start} to ${times.end}.` : 'Quiet hours turned off.' });

  if (done) dialogOpen.value = false;
}

function openDialog() {
  form.value = { ...saved.value };
  openField.value = '';
  dialogOpen.value = true;
}

/** The box shows what is saved, so it only gets its tick once the times are. */
function toggle(event: Event) {
  rings.value += 1;
  (event.target as HTMLInputElement).checked = isOn.value;
  if (isOn.value) save(null);
  else openDialog();
}
</script>

<template>
  <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800">
    <div class="flex items-center gap-3">
      <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
        <span class="quiet-bell">
          <input type="checkbox" :checked="isOn" :disabled="isSaving" aria-label="Quiet hours" aria-describedby="quiet-hours-hint" @change="toggle">
          <component :is="isOn ? BellOff : Bell" :key="rings" class="h-6 w-6" :class="{ 'bell-ring': rings }" aria-hidden="true" />
        </span>
        <span class="text-base font-bold">Quiet hours</span>
      </label>
      <button v-if="isOn" class="tap rounded-lg px-3 text-sm font-bold text-water" type="button" :disabled="isSaving" @click="openDialog">Change</button>
    </div>
    <p id="quiet-hours-hint" class="mt-2 text-center text-sm font-medium text-slate-600 dark:text-slate-300">{{ isOn ? `No reminders from ${saved.start} to ${saved.end}` : 'Hold back all reminders for part of the day' }}</p>
  </div>
  <BaseDialog v-if="dialogOpen" title="Quiet hours" description="Applies to all your reminders. A daily summary still arrives at the time you chose." @close="dialogOpen = false">
    <div class="space-y-3">
      <TimeField v-model="form.start" label="Quiet from" :open="openField === 'start'" :disabled="isSaving" @toggle="toggleField('start')" />
      <TimeField v-model="form.end" label="Quiet until" :open="openField === 'end'" :disabled="isSaving" @toggle="toggleField('end')" />
      <p v-if="form.start === form.end" class="text-sm font-medium text-rose-700 dark:text-rose-300" role="alert">Choose two different times.</p>
      <div class="grid grid-cols-2 gap-3">
        <SweepButton tone="quiet" label="Cancel" :icon="X" :disabled="isSaving" @click="dialogOpen = false" />
        <SweepButton :icon="Moon" :label="isPending('save-quiet-hours') ? 'Saving…' : 'Save'" :disabled="isSaving || form.start === form.end" @click="save(form)" />
      </div>
    </div>
  </BaseDialog>
</template>
