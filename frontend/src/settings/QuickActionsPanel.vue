<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Pencil, Save, Trash2 } from 'lucide-vue-next';
import { api, toApiError, type NfcTag, type QuickAction } from '../api';
import { focusField } from '../dom';
import { hydrationFactorLabel, hydrationFactorValue } from '../format';
import { clearFieldError, clearFieldErrors, errorDetail, flagValue, normalizedId, parseOptionalMl, setFieldError, textValue, type FieldErrors } from '../forms';
import { quickIcon } from '../icons';
import { defaultDrinkTypeId, drinkTypes, drinkTypesMissing, effectiveVolumeLabel, enabledContainers, fallbackDrinkType, findContainer, findDrinkType, findQuickAction, isBuiltInCustomQuickAction, isPending, isSaving, nfcTags, quickActions, quickActionsSorted, quickActionSubtitle, refreshStats, runMutation, showToast } from '../store';
import SettingsCard from './SettingsCard.vue';
import SegmentedControl from '../components/SegmentedControl.vue';
import FillButton from '../components/FillButton.vue';
import SwipeRow from '../components/SwipeRow.vue';
import HoldButton from '../components/HoldButton.vue';
import ToggleSwitch from '../components/ToggleSwitch.vue';

const QUICK_ACTION_INPUT_MODES: { value: QuickActionInputMode; label: string }[] = [
  { value: 'volume', label: 'Direct' },
  { value: 'container', label: 'Container' },
];

type QuickActionInputMode = 'volume' | 'container';
const quickActionErrors = ref<FieldErrors>({});
const quickActionInputMode = ref<QuickActionInputMode>('volume');

const quickActionForm = ref({
  id: null as number | null,
  label: '',
  volume_ml: '250',
  drink_type_id: 1 as number | null,
  container_id: null as number | null,
  is_enabled: true,
});

const quickActionNameInput = ref<HTMLInputElement | null>(null);
const quickActionVolumeInput = ref<HTMLInputElement | null>(null);
const quickActionContainerInput = ref<HTMLSelectElement | null>(null);
const quickActionFormDrinkType = computed(() => findDrinkType(quickActionForm.value.drink_type_id) ?? fallbackDrinkType.value);
const quickActionFormHydrationFactor = computed(() => hydrationFactorValue(quickActionFormDrinkType.value?.hydration_factor ?? 1));
const quickActionUsesContainer = computed(() => quickActionInputMode.value === 'container');
const quickActionUsesDirectVolume = computed(() => quickActionInputMode.value === 'volume');
const editingQuickAction = computed(() => findQuickAction(quickActionForm.value.id));
const quickActionAllowsBlankVolume = computed(() => Boolean(editingQuickAction.value && isBuiltInCustomQuickAction(editingQuickAction.value)));
const quickActionSelectedContainer = computed(() => findContainer(quickActionForm.value.container_id));
const quickActionVolumeText = computed(() => textValue(quickActionForm.value.volume_ml));

const quickActionFormVolume = computed(() => {
  if (quickActionUsesContainer.value) {
    return quickActionSelectedContainer.value?.capacity_ml ?? null;
  }

  const parsed = parseOptionalMl(quickActionForm.value.volume_ml);
  return parsed !== null && parsed > 0 ? parsed : null;
});

const quickActionHydrationPreview = computed(() => `${hydrationFactorLabel(quickActionFormHydrationFactor.value)} · ${effectiveVolumeLabel(quickActionFormVolume.value ?? 0, quickActionFormHydrationFactor.value)}`);

function validateQuickActionForm(): boolean {
  clearFieldErrors(quickActionErrors);

  if (quickActionForm.value.label.trim() === '') {
    setFieldError(quickActionErrors, 'label', 'Quick action name is required.');
  }

  if (quickActionUsesDirectVolume.value) {
    const volumeText = quickActionVolumeText.value.trim();
    const volume = parseOptionalMl(quickActionForm.value.volume_ml);
    if (volumeText === '' && !quickActionAllowsBlankVolume.value) {
      setFieldError(quickActionErrors, 'volume_ml', 'Enter a volume for Direct mode.');
    } else if (volumeText !== '' && (volume === null || volume < 1 || volume > 10000)) {
      setFieldError(quickActionErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    }
  }

  if (quickActionUsesContainer.value && !quickActionForm.value.container_id) {
    setFieldError(quickActionErrors, 'container_id', 'Choose a container for Container mode.');
  }

  if (!quickActionForm.value.drink_type_id) {
    setFieldError(quickActionErrors, 'drink_type_id', 'Choose a drink type.');
  }

  return Object.keys(quickActionErrors.value).length === 0;
}

function validateQuickActionVolumeField() {
  if (!quickActionUsesDirectVolume.value) {
    clearFieldError(quickActionErrors, 'volume_ml');
    return;
  }

  const volumeText = quickActionVolumeText.value.trim();
  const volume = parseOptionalMl(quickActionForm.value.volume_ml);

  if (volumeText === '') {
    if (quickActionAllowsBlankVolume.value) {
      clearFieldError(quickActionErrors, 'volume_ml');
    } else {
      setFieldError(quickActionErrors, 'volume_ml', 'Enter a volume for Direct mode.');
    }
    return;
  }

  if (volume === null || volume < 1 || volume > 10000) {
    setFieldError(quickActionErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return;
  }

  clearFieldError(quickActionErrors, 'volume_ml');
}

function applyQuickActionApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('label')) {
    setFieldError(quickActionErrors, 'label', 'Quick action name is required.');
    return true;
  }

  if (detail.includes('volume_ml')) {
    setFieldError(quickActionErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return true;
  }

  if (detail.includes('drink_type_id')) {
    setFieldError(quickActionErrors, 'drink_type_id', 'Choose a drink type.');
    return true;
  }

  if (detail.includes('container_id')) {
    setFieldError(quickActionErrors, 'container_id', 'Choose a container for Container mode.');
    return true;
  }

  return false;
}

function resetQuickActionForm() {
  quickActionInputMode.value = 'volume';
  quickActionForm.value = {
    id: null,
    label: '',
    volume_ml: '250',
    drink_type_id: defaultDrinkTypeId.value,
    container_id: null,
    is_enabled: true,
  };
  clearFieldErrors(quickActionErrors);
}

function editQuickAction(action: QuickAction) {
  quickActionInputMode.value = action.container_id ? 'container' : 'volume';
  quickActionForm.value = {
    id: action.id,
    label: action.label,
    volume_ml: action.container_id ? '' : (action.volume_ml === null ? '' : String(action.volume_ml)),
    drink_type_id: action.drink_type_id ?? defaultDrinkTypeId.value,
    container_id: action.container_id,
    is_enabled: flagValue(action.is_enabled),
  };
  clearFieldErrors(quickActionErrors);
  focusField(action.container_id ? quickActionContainerInput : quickActionVolumeInput);
}

function openNewQuickActionForm() {
  resetQuickActionForm();
  focusField(quickActionNameInput);
}

function setQuickActionInputMode(mode: QuickActionInputMode) {
  quickActionInputMode.value = mode;

  if (mode === 'container') {
    quickActionForm.value.volume_ml = '';
    quickActionForm.value.container_id = enabledContainers.value[0]?.id ?? null;
    clearFieldError(quickActionErrors, 'volume_ml');
    return;
  }

  const selectedCapacity = quickActionSelectedContainer.value?.capacity_ml ?? null;
  quickActionForm.value.container_id = null;
  if (quickActionVolumeText.value.trim() === '') {
    quickActionForm.value.volume_ml = selectedCapacity ? String(selectedCapacity) : (quickActionAllowsBlankVolume.value ? '' : '250');
  }
  clearFieldError(quickActionErrors, 'container_id');
}

function suggestQuickActionIcon(label: string, volumeMl: number | null) {
  const normalized = label.toLowerCase();
  if (normalized.includes('bottle') || (volumeMl !== null && volumeMl >= 500)) return 'bottle';
  if (normalized.includes('glass') || normalized.includes('cup') || normalized.includes('tea')) return 'glass-water';
  if (volumeMl === null) return 'plus';
  return 'sip';
}

function suggestQuickActionColor(drinkTypeId: number | null) {
  return findDrinkType(drinkTypeId)?.color ?? '#1479f2';
}

async function toggleQuickAction(action: QuickAction) {
  const enable = !flagValue(action.is_enabled);
  if (!enable && !confirmLinkedTags(action, 'Turn it off')) {
    return;
  }

  await runMutation('toggle-quick-action', async () => {
    await api.updateQuickAction(action.id, { is_enabled: enable ? 1 : 0 });
    quickActions.value = (await api.quickActions()).items;
  }, {
    successMessage: enable ? 'Quick action turned on.' : 'Quick action turned off.',
  });
}

async function saveQuickAction() {
  if (!validateQuickActionForm()) {
    return;
  }

  const editingId = quickActionForm.value.id;
  const editing = editingQuickAction.value;
  if (editing && flagValue(editing.is_enabled) && !quickActionForm.value.is_enabled && !confirmLinkedTags(editing, 'Turn it off')) {
    return;
  }

  const volumeText = quickActionVolumeText.value.trim();
  const volumeMl = quickActionUsesContainer.value
    ? null
    : (volumeText === '' ? null : parseOptionalMl(quickActionForm.value.volume_ml));
  const containerId = quickActionUsesContainer.value ? (quickActionForm.value.container_id || null) : null;

  const success = await runMutation(editingId ? 'update-quick-action' : 'create-quick-action', async () => {
    const payload = {
      label: quickActionForm.value.label.trim(),
      volume_ml: volumeMl,
      drink_type_id: quickActionForm.value.drink_type_id,
      container_id: containerId,
      icon: suggestQuickActionIcon(quickActionForm.value.label.trim(), volumeMl ?? quickActionSelectedContainer.value?.capacity_ml ?? null),
      color: suggestQuickActionColor(quickActionForm.value.drink_type_id),
      is_enabled: quickActionForm.value.is_enabled,
      sort_order: editingId
        ? quickActions.value.find((item) => item.id === editingId)?.sort_order ?? 0
        : ((Math.max(0, ...quickActions.value.map((item) => item.sort_order)) || 0) + 10),
    };

    if (editingId) {
      await api.updateQuickAction(editingId, payload);
    } else {
      await api.createQuickAction(payload);
    }

    quickActions.value = (await api.quickActions()).items;
    await refreshStats();
  }, {
    successMessage: editingId ? 'Quick action saved.' : 'Quick action created.',
    onError: applyQuickActionApiValidation,
  });

  if (success) {
    resetQuickActionForm();
  }
}

async function deleteQuickAction(action: QuickAction) {
  if (isBuiltInCustomQuickAction(action)) {
    showToast('warning', 'Built-in Custom action cannot be deleted.');
    return;
  }

  if (!confirmLinkedTags(action, 'Delete it')) {
    return;
  }

  const success = await runMutation('delete-quick-action', async () => {
    await api.deleteQuickAction(action.id);
    quickActions.value = (await api.quickActions()).items;
  }, {
    successMessage: 'Quick action deleted.',
  });

  if (success && quickActionForm.value.id === action.id) {
    resetQuickActionForm();
  }
}

function linkedTags(action: QuickAction): NfcTag[] {
  return nfcTags.value.filter((tag) => flagValue(tag.is_enabled) && normalizedId(tag.quick_action_id) === normalizedId(action.id));
}

function linkedTagsLabel(action: QuickAction): string {
  const labels = linkedTags(action).map((tag) => `"${tag.label}"`);
  return `NFC ${labels.length === 1 ? 'tag' : 'tags'} ${labels.join(', ')}`;
}

/** A tag keeps pointing at its quick action, so scanning it fails once the action is off or gone. */
function confirmLinkedTags(action: QuickAction, verb: string): boolean {
  return linkedTags(action).length === 0
    || window.confirm(`${linkedTagsLabel(action)} will show an error and log nothing without "${action.label}". ${verb} anyway?`);
}

resetQuickActionForm();

// Drink types may still be loading when this page opens.
watch(defaultDrinkTypeId, (id) => {
  if (quickActionForm.value.id === null) {
    quickActionForm.value.drink_type_id = id;
  }
});
</script>

<template>
  <SettingsCard title="Quick actions" description="Shortcuts for the Today screen and NFC tags." split>
    <template #actions>
      <button class="tap rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="openNewQuickActionForm">New action</button>
    </template>
    <div>
    <h3 class="mb-3 text-sm font-black uppercase tracking-[0.18em] text-slate-400 dark:text-slate-500">{{ quickActionForm.id ? 'Edit action' : 'Create new action' }}</h3>
    <form class="space-y-3" @submit.prevent="saveQuickAction">
      <label class="block">
        <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
        <input
          ref="quickActionNameInput"
          v-model="quickActionForm.label"
          :aria-invalid="quickActionErrors.label ? 'true' : 'false'"
          :disabled="isSaving"
          class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
          :class="quickActionErrors.label ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
          type="text"
        >
        <p v-if="quickActionErrors.label" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.label }}</p>
      </label>
      <SegmentedControl :model-value="quickActionInputMode" :options="QUICK_ACTION_INPUT_MODES" :disabled="isSaving" label="Amount from" @update:model-value="setQuickActionInputMode" />
      <div class="grid grid-cols-2 gap-3">
        <label v-if="quickActionUsesDirectVolume" class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Volume</span>
          <input
            ref="quickActionVolumeInput"
            v-model="quickActionForm.volume_ml"
            :aria-invalid="quickActionErrors.volume_ml ? 'true' : 'false'"
            :disabled="isSaving"
            class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
            :class="quickActionErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
            type="text"
            inputmode="numeric"
            pattern="[0-9]*"
            @blur="validateQuickActionVolumeField"
          >
          <p v-if="quickActionErrors.volume_ml" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.volume_ml }}</p>
        </label>
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Drink type</span>
          <select
            v-model.number="quickActionForm.drink_type_id"
            :aria-invalid="quickActionErrors.drink_type_id ? 'true' : 'false'"
            :disabled="isSaving || drinkTypesMissing"
            class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
            :class="quickActionErrors.drink_type_id ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
          >
            <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
          </select>
          <p v-if="quickActionErrors.drink_type_id" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.drink_type_id }}</p>
        </label>
      </div>
      <label v-if="quickActionUsesContainer" class="block">
        <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Container</span>
        <select ref="quickActionContainerInput" v-model.number="quickActionForm.container_id" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="quickActionErrors.container_id ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" :disabled="isSaving || enabledContainers.length === 0">
          <option :value="null">Choose container</option>
          <option v-for="container in enabledContainers" :key="container.id" :value="container.id">{{ container.name }} · {{ container.capacity_ml }} ml</option>
        </select>
        <p v-if="quickActionErrors.container_id" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ quickActionErrors.container_id }}</p>
      </label>
      <p v-if="quickActionUsesContainer && enabledContainers.length === 0" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        Add a container first to use Container mode.
      </p>
      <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
        <input v-model="quickActionForm.is_enabled" :disabled="isSaving" class="h-4 w-4" type="checkbox">
        Enabled
      </label>
      <p v-if="quickActionForm.drink_type_id && quickActionFormVolume !== null" class="text-sm font-medium text-slate-500 dark:text-slate-400">
        {{ quickActionHydrationPreview }}
      </p>
      <p v-else-if="quickActionUsesContainer && !quickActionForm.container_id" class="text-sm font-medium text-slate-500 dark:text-slate-400">
        Pick container to preview derived volume.
      </p>
      <p v-if="drinkTypesMissing" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
        No drink types found. Add Water, Tea, Coffee, or Sports drink first.
      </p>
      <div class="grid grid-cols-2 gap-3">
        <button class="tap flex items-center justify-center gap-2 rounded-lg bg-water px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="isSaving || drinkTypesMissing">
          <Save class="h-5 w-5" />
          {{ isPending(quickActionForm.id ? 'update-quick-action' : 'create-quick-action') ? 'Saving…' : (quickActionForm.id ? 'Save' : 'Create') }}
        </button>
        <button class="tap rounded-lg border border-slate-300 px-4 py-3 font-bold dark:border-slate-700" type="button" :disabled="isSaving" @click="resetQuickActionForm">Cancel</button>
      </div>
    </form>
    </div>
    <div class="space-y-2">
      <h3 class="text-sm font-black uppercase tracking-[0.18em] text-slate-400 dark:text-slate-500">Existing actions</h3>
      <p class="touch-only text-xs font-semibold text-slate-500 dark:text-slate-400">Swipe a row left to delete it.</p>
      <div v-if="quickActionsSorted.length === 0" class="rounded-lg bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        No quick actions yet.
      </div>
      <SwipeRow v-for="action in quickActionsSorted" :key="action.id" :remove="() => deleteQuickAction(action)" :disabled="isSaving" :locked="isBuiltInCustomQuickAction(action) ? 'Built-in' : undefined">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex min-w-0 gap-3 transition" :class="{ 'opacity-50 grayscale': !flagValue(action.is_enabled) }">
            <component :is="quickIcon(action)" class="tint mt-0.5 h-6 w-6 shrink-0" :style="{ '--tint': action.color }" aria-hidden="true" />
            <div class="min-w-0">
              <p class="font-bold">{{ action.label }}</p>
              <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ quickActionSubtitle(action) }}</p>
              <div class="mt-1 flex flex-wrap items-center gap-2">
                <p class="text-xs font-semibold" :class="flagValue(action.is_enabled) ? 'text-water' : 'text-slate-500 dark:text-slate-400'">{{ flagValue(action.is_enabled) ? 'Enabled' : 'Disabled' }}</p>
                <span v-if="isBuiltInCustomQuickAction(action)" class="rounded-full bg-slate-200 px-2 py-0.5 text-[11px] font-bold text-slate-700 dark:bg-slate-700 dark:text-slate-200">Built-in</span>
              </div>
            </div>
          </div>
          <div class="flex shrink-0 items-center justify-end gap-2">
            <ToggleSwitch :on="flagValue(action.is_enabled)" :label="`${action.label} enabled`" :disabled="isSaving" @toggle="toggleQuickAction(action)" />
            <FillButton :label="`Edit ${action.label}`" tip="Edit" :disabled="isSaving" @click="editQuickAction(action)"><Pencil class="h-5 w-5" aria-hidden="true" /></FillButton>
            <HoldButton icon class="mouse-only" :label="`Delete ${action.label}`" :disabled="isSaving || isBuiltInCustomQuickAction(action)" :tip="isBuiltInCustomQuickAction(action) ? 'Built-in, cannot be deleted' : undefined" @confirm="deleteQuickAction(action)"><Trash2 class="h-5 w-5" aria-hidden="true" /></HoldButton>
          </div>
        </div>
        <p v-if="linkedTags(action).length" class="mt-2 text-xs font-semibold" :class="flagValue(action.is_enabled) ? 'text-slate-500 dark:text-slate-400' : 'text-amber-700 dark:text-amber-300'">
          {{ flagValue(action.is_enabled) ? `Used by ${linkedTagsLabel(action)}.` : `${linkedTagsLabel(action)} cannot log while this is off.` }}
        </p>
      </SwipeRow>
    </div>
  </SettingsCard>
</template>
