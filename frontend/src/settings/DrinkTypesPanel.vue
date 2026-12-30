<script setup lang="ts">
import { computed, ref } from 'vue';
import { BarChart3, CupSoda, Droplet, Save, Trash2 } from 'lucide-vue-next';
import { api, toApiError, type DrinkType } from '../api';
import { focusField } from '../dom';
import { hydrationBadgeClass, hydrationFactorLabel, hydrationFactorValue } from '../format';
import { clearFieldError, clearFieldErrors, errorDetail, flagValue, parseOptionalDecimal, setFieldError, type FieldErrors } from '../forms';
import { drinkIcon } from '../icons';
import { customDrinkTypeId, defaultDrinkTypeId, drinkTypes, drinkTypesMissing, isPending, isSaving, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';
import HoldButton from '../components/HoldButton.vue';

const drinkTypeErrors = ref<FieldErrors>({});

const drinkTypeForm = ref({
  id: null as number | null,
  name: '',
  hydration_factor: '1.00',
  is_default: false,
});

const drinkTypeNameInput = ref<HTMLInputElement | null>(null);
const drinkTypeFormFactor = computed(() => parseOptionalDecimal(drinkTypeForm.value.hydration_factor));

const drinkTypeFormFactorPreview = computed(() => (
  drinkTypeFormFactor.value === null
    ? 'Enter a valid hydration factor.'
    : hydrationFactorLabel(drinkTypeFormFactor.value)
));

function validateDrinkTypeForm(): boolean {
  clearFieldErrors(drinkTypeErrors);

  if (drinkTypeForm.value.name.trim() === '') {
    setFieldError(drinkTypeErrors, 'name', 'Drink type name is required.');
  }

  const factor = parseOptionalDecimal(drinkTypeForm.value.hydration_factor);
  if (factor === null || factor < 0.1 || factor > 2) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
  }

  return Object.keys(drinkTypeErrors.value).length === 0;
}

function validateDrinkTypeFactorField() {
  const factor = parseOptionalDecimal(drinkTypeForm.value.hydration_factor);

  if (factor === null || factor < 0.1 || factor > 2) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
    return;
  }

  clearFieldError(drinkTypeErrors, 'hydration_factor');
}

function applyDrinkTypeApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('name')) {
    setFieldError(drinkTypeErrors, 'name', 'Drink type name is required.');
    return true;
  }

  if (detail.includes('hydration_factor')) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
    return true;
  }

  return false;
}

function resetDrinkTypeForm() {
  drinkTypeForm.value = {
    id: null,
    name: '',
    hydration_factor: '1.00',
    is_default: false,
  };
  clearFieldErrors(drinkTypeErrors);
}

function editDrinkType(drink: DrinkType) {
  drinkTypeForm.value = {
    id: drink.id,
    name: drink.name,
    hydration_factor: String(drink.hydration_factor),
    is_default: flagValue(drink.is_default),
  };
  clearFieldErrors(drinkTypeErrors);
  focusField(drinkTypeNameInput);
}

async function saveDrinkType() {
  if (!validateDrinkTypeForm()) {
    return;
  }

  const editingId = drinkTypeForm.value.id;
  const hydrationFactor = parseOptionalDecimal(drinkTypeForm.value.hydration_factor);
  if (hydrationFactor === null) {
    setFieldError(drinkTypeErrors, 'hydration_factor', 'Hydration factor must be between 0.1 and 2.0.');
    return;
  }

  const payload = {
    name: drinkTypeForm.value.name.trim(),
    hydration_factor: hydrationFactor,
    is_default: drinkTypeForm.value.is_default,
    color: editingId ? undefined : '#1479f2',
    sort_order: editingId ? undefined : ((drinkTypes.value.length + 1) * 10),
  };

  const success = await runMutation(editingId ? 'update-drink-type' : 'create-drink-type', async () => {
    if (editingId) {
      await api.updateDrinkType(editingId, payload);
    } else {
      await api.createDrinkType(payload);
    }

    drinkTypes.value = (await api.drinkTypes()).items;
    if (!customDrinkTypeId.value) {
      customDrinkTypeId.value = defaultDrinkTypeId.value;
    }
  }, {
    successMessage: editingId ? 'Drink type saved.' : 'Drink type created.',
    onError: applyDrinkTypeApiValidation,
  });

  if (success) {
    resetDrinkTypeForm();
  }
}

async function deleteDrinkType(drink: DrinkType) {
  const success = await runMutation('delete-drink-type', async () => {
    await api.deleteDrinkType(drink.id);
    drinkTypes.value = (await api.drinkTypes()).items;
  }, {
    successMessage: 'Drink type deleted.',
  });

  if (success && drinkTypeForm.value.id === drink.id) {
    resetDrinkTypeForm();
  }
}

resetDrinkTypeForm();
</script>

<template>
  <SettingsCard title="Drink types" description="What you drink and how much it hydrates.">
    <div class="mt-3 space-y-3">
      <form class="space-y-3" @submit.prevent="saveDrinkType">
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
          <input ref="drinkTypeNameInput" v-model="drinkTypeForm.name" :aria-invalid="drinkTypeErrors.name ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="drinkTypeErrors.name ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text">
          <p v-if="drinkTypeErrors.name" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ drinkTypeErrors.name }}</p>
        </label>
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Hydration factor</span>
          <input v-model="drinkTypeForm.hydration_factor" :aria-invalid="drinkTypeErrors.hydration_factor ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="drinkTypeErrors.hydration_factor ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text" inputmode="decimal" @blur="validateDrinkTypeFactorField">
          <p v-if="drinkTypeErrors.hydration_factor" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ drinkTypeErrors.hydration_factor }}</p>
        </label>
        <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
          <input v-model="drinkTypeForm.is_default" :disabled="isSaving" class="h-4 w-4" type="checkbox">
          Default drink
        </label>
        <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ drinkTypeFormFactorPreview }}</p>
        <div class="grid grid-cols-2 gap-3">
          <button class="tap flex items-center justify-center gap-2 rounded-lg bg-water px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving">
            <Save class="h-5 w-5" />
            {{ isPending(drinkTypeForm.id ? 'update-drink-type' : 'create-drink-type') ? 'Saving…' : (drinkTypeForm.id ? 'Save' : 'Create') }}
          </button>
          <button class="tap rounded-lg border border-slate-300 px-4 py-3 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetDrinkTypeForm">Cancel</button>
        </div>
      </form>
      <div v-if="drinkTypesMissing" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
        No drink types found. Recommended defaults: Water 1.0, Tea 0.9, Coffee 0.8, Sports drink 1.0.
      </div>
      <div v-for="drink in drinkTypes" :key="drink.id" class="rounded-2xl border border-slate-200 bg-gradient-to-r from-white to-slate-50 px-3 py-3 shadow-sm transition dark:border-slate-700 dark:from-slate-900 dark:to-slate-800">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <span class="flex items-center gap-2 font-bold">
              <component :is="drinkIcon(drink.name)" class="tint h-5 w-5 shrink-0" :style="{ '--tint': drink.color }" aria-hidden="true" />
              <span class="truncate">{{ drink.name }}</span>
            </span>
            <div class="mt-2 flex flex-wrap items-center gap-2">
              <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold" :class="hydrationBadgeClass(drink.hydration_factor)">
                <Droplet class="h-3.5 w-3.5" />
                {{ hydrationFactorValue(drink.hydration_factor).toFixed(2) }}x
              </span>
              <span v-if="flagValue(drink.is_default)" class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-200">Default</span>
              <span class="inline-flex items-center gap-1 rounded-full bg-cyan-100 px-2.5 py-1 text-xs font-bold text-cyan-700 dark:bg-cyan-950/60 dark:text-cyan-200">
                <CupSoda class="h-3.5 w-3.5" />
                Custom
              </span>
              <span class="inline-flex items-center gap-1 rounded-full bg-violet-100 px-2.5 py-1 text-xs font-bold text-violet-700 dark:bg-violet-950/60 dark:text-violet-200">
                <BarChart3 class="h-3.5 w-3.5" />
                Quick
              </span>
            </div>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <button class="tap inline-flex min-w-[84px] items-center justify-center rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold transition hover:border-slate-400 dark:border-slate-700" type="button" :disabled="isSaving" @click="editDrinkType(drink)">Edit</button>
            <HoldButton class="tap inline-flex min-w-[84px] items-center justify-center gap-2 rounded-xl border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 transition hover:border-rose-400 dark:border-rose-800 dark:text-rose-300" :disabled="isSaving" @confirm="deleteDrinkType(drink)" :label="`Delete ${drink.name}`"><Trash2 class="h-4 w-4" /> Delete</HoldButton>
          </div>
        </div>
      </div>
    </div>
  </SettingsCard>
</template>
