<script setup lang="ts">
import { computed, ref } from 'vue';
import { api, toApiError } from '../api';
import { hydrationFactorLabel, hydrationFactorValue } from '../format';
import { clearFieldErrors, errorDetail, setFieldError, type FieldErrors } from '../forms';
import { customContainerId, customDrinkTypeId, customOpen, customVolume, defaultDrinkTypeId, drinkTypes, drinkTypesMissing, effectiveVolumeLabel, enabledContainers, fallbackDrinkType, findDrinkType, isPending, isSaving, refreshStats, runMutation } from '../store';

const customNote = ref('');
const customErrors = ref<FieldErrors>({});
const selectedCustomDrinkType = computed(() => findDrinkType(customDrinkTypeId.value) ?? fallbackDrinkType.value);
const customHydrationFactor = computed(() => hydrationFactorValue(selectedCustomDrinkType.value?.hydration_factor ?? 1));
const customHydrationPreview = computed(() => `${hydrationFactorLabel(customHydrationFactor.value)} · ${effectiveVolumeLabel(Number(customVolume.value) || 0, customHydrationFactor.value)}`);

function validateCustomForm(): boolean {
  clearFieldErrors(customErrors);

  const volume = Number(customVolume.value);
  if (!Number.isFinite(volume) || volume < 1 || volume > 10000) {
    setFieldError(customErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
  }

  if (!customDrinkTypeId.value) {
    setFieldError(customErrors, 'drink_type_id', 'Choose a drink type first.');
  }

  return Object.keys(customErrors.value).length === 0;
}

function applyCustomApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('volume_ml')) {
    setFieldError(customErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return true;
  }

  if (detail.includes('drink_type_id')) {
    setFieldError(customErrors, 'drink_type_id', 'Choose a drink type first.');
    return true;
  }

  return false;
}

async function logCustom() {
  if (!validateCustomForm()) {
    return;
  }

  const success = await runMutation('log-custom', async () => {
    await api.logIntake({
      volume_ml: customVolume.value,
      drink_type_id: customDrinkTypeId.value,
      container_id: customContainerId.value,
      note: customNote.value || null,
    });
    await refreshStats();
  }, {
    successMessage: `${customVolume.value} ml logged.`,
    onError: applyCustomApiValidation,
  });

  if (success) {
    customOpen.value = false;
    customNote.value = '';
    customContainerId.value = null;
    customDrinkTypeId.value = defaultDrinkTypeId.value;
    clearFieldErrors(customErrors);
  }
}

function closeCustom() {
  customOpen.value = false;
}
</script>

<template>
  <div v-if="customOpen" class="fixed inset-0 z-20 grid place-items-end bg-slate-950/50 p-3 sm:place-items-center">
    <div class="w-full max-w-[520px] rounded-2xl bg-white p-4 shadow-calm dark:bg-slate-900">
      <h2 class="mb-1 text-lg font-extrabold">Custom intake</h2>
      <p class="mb-4 text-sm font-medium text-slate-500 dark:text-slate-400">Pick drink type and optional container before logging.</p>
      <form class="space-y-3" @submit.prevent="logCustom">
        <input
          v-model.number="customVolume"
          :aria-invalid="customErrors.volume_ml ? 'true' : 'false'"
          :disabled="isSaving"
          class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
          :class="customErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
          type="number"
          min="1"
          max="10000"
          aria-label="Custom volume"
        >
        <p v-if="customErrors.volume_ml" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ customErrors.volume_ml }}</p>
        <div v-if="drinkTypesMissing" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
          No drink types found. Add Water, Tea, Coffee, or Sports drink in Settings first.
        </div>
        <select v-model.number="customDrinkTypeId" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Drink type">
          <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
        </select>
        <p v-if="customErrors.drink_type_id" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ customErrors.drink_type_id }}</p>
        <p v-else-if="customDrinkTypeId" class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ customHydrationPreview }}</p>
        <select v-model.number="customContainerId" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Container">
          <option :value="null">No container</option>
          <option v-for="container in enabledContainers" :key="container.id" :value="container.id">{{ container.name }} · {{ container.capacity_ml }} ml</option>
        </select>
        <textarea v-model="customNote" class="min-h-24 w-full rounded-lg border border-slate-300 bg-white px-3 py-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Note"></textarea>
        <div class="grid grid-cols-2 gap-3">
          <button class="tap rounded-lg border border-slate-300 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="closeCustom">Cancel</button>
          <button class="tap rounded-lg bg-water font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">{{ isPending('log-custom') ? 'Logging…' : 'Log' }}</button>
        </div>
      </form>
    </div>
  </div>
</template>
