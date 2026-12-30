<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Plus, Trash2 } from 'lucide-vue-next';
import { api, toApiError, type NfcTag } from '../api';
import { clearFieldErrors, errorDetail, flagValue, setFieldError, type FieldErrors } from '../forms';
import { activeQuickActions, createdNfcTag, defaultDrinkTypeId, drinkTypeName, drinkTypes, drinkTypesMissing, enabledContainers, findContainer, findQuickAction, formatVolume, isPending, isSaving, nfcTags, quickActionSubtitle, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';
import SegmentedControl from '../components/SegmentedControl.vue';
import HoldButton from '../components/HoldButton.vue';
import ToggleSwitch from '../components/ToggleSwitch.vue';

type NfcInputMode = 'volume' | 'container' | 'quick-action';
const NFC_INPUT_MODES: { value: NfcInputMode; label: string }[] = [
  { value: 'volume', label: 'Direct' },
  { value: 'container', label: 'Container' },
  { value: 'quick-action', label: 'Quick' },
];

const nfcForm = ref({
  label: 'Desk glass',
  mode: 'confirmation_page',
  action_type: 'log_intake',
  quick_action_id: null as number | null,
  volume_ml: 250,
  drink_type_id: defaultDrinkTypeId.value,
  container_id: null as number | null,
  custom_url: '',
});

const NFC_MODES: Record<string, { label: string; hint: string }> = {
  confirmation_page: { label: 'Confirm', hint: 'Runs the action, then shows the result with a dashboard button.' },
  silent_log: { label: 'Silent', hint: 'Runs the action, shows the result for a moment, then opens the dashboard.' },
  dashboard_redirect: { label: 'Dashboard', hint: 'Runs the action, then opens the dashboard straight away.' },
  custom_url_redirect: { label: 'Custom URL', hint: 'Opens your URL. Logs nothing.' },
};

const NFC_ACTIONS: Record<string, string> = { log_intake: 'Log', undo_last: 'Undo last', custom_url: 'Custom URL' };
const nfcErrors = ref<FieldErrors>({});
const nfcInputMode = ref<NfcInputMode>('volume');
const volumeQuickActions = computed(() => activeQuickActions.value.filter((item) => item.volume_ml || item.container_id));
const nfcUsesQuickAction = computed(() => nfcInputMode.value === 'quick-action');
const nfcUsesContainer = computed(() => nfcInputMode.value === 'container');
const nfcUsesDirectVolume = computed(() => nfcInputMode.value === 'volume');

function validateNfcForm(): boolean {
  clearFieldErrors(nfcErrors);

  const needsCustomUrl = nfcForm.value.mode === 'custom_url_redirect' || nfcForm.value.action_type === 'custom_url';
  if (needsCustomUrl) {
    const customUrl = nfcForm.value.custom_url.trim();
    if (customUrl === '') {
      setFieldError(nfcErrors, 'custom_url', 'Custom URL is required.');
    } else {
      try {
        new URL(customUrl);
      } catch {
        setFieldError(nfcErrors, 'custom_url', 'Enter a valid absolute URL.');
      }
    }
  }

  if (nfcForm.value.mode === 'custom_url_redirect' && nfcForm.value.action_type !== 'custom_url') {
    setFieldError(nfcErrors, 'action_type', 'Use action "Custom URL" when mode is Custom URL.');
  }

  if (nfcForm.value.action_type === 'log_intake' && nfcUsesDirectVolume.value) {
    const volume = Number(nfcForm.value.volume_ml);
    if (!Number.isFinite(volume) || volume < 1 || volume > 10000) {
      setFieldError(nfcErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    }
  }

  if (nfcForm.value.action_type === 'log_intake' && nfcUsesContainer.value && !nfcForm.value.container_id) {
    setFieldError(nfcErrors, 'container_id', 'Choose a container for container-based logging.');
  }

  return Object.keys(nfcErrors.value).length === 0;
}

function applyNfcApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('custom_url')) {
    setFieldError(nfcErrors, 'custom_url', 'Enter a valid absolute URL.');
    return true;
  }

  if (detail.includes('action_type')) {
    setFieldError(nfcErrors, 'action_type', 'Use action "Custom URL" when mode is Custom URL.');
    return true;
  }

  if (detail.includes('volume_ml')) {
    setFieldError(nfcErrors, 'volume_ml', 'Volume must be between 1 and 10000 ml.');
    return true;
  }

  if (detail.includes('container_id')) {
    setFieldError(nfcErrors, 'container_id', 'Choose a container for container-based logging.');
    return true;
  }

  return false;
}

function nfcTagMeta(tag: NfcTag) {
  const action = findQuickAction(tag.quick_action_id);
  const parts = [action ? action.label : (tag.volume_ml ? formatVolume(tag.volume_ml) : 'Custom amount')];

  if (!action) {
    parts.push(drinkTypeName(tag.drink_type_id));
    const container = findContainer(tag.container_id);
    if (container) {
      parts.push(container.name);
    }
  }

  return parts.join(' · ');
}

function tagActionUnavailable(tag: NfcTag): boolean {
  return Boolean(tag.quick_action_id) && !flagValue(findQuickAction(tag.quick_action_id)?.is_enabled);
}

// The shown URL belongs to the tag just created, not to the settings being edited next.
watch(nfcForm, () => {
  createdNfcTag.value = null;
}, { deep: true });

function setNfcInputMode(mode: NfcInputMode) {
  nfcInputMode.value = mode;

  if (mode === 'quick-action') {
    nfcForm.value.quick_action_id = volumeQuickActions.value[0]?.id ?? null;
    nfcForm.value.container_id = null;
    return;
  }

  nfcForm.value.quick_action_id = null;

  if (mode === 'container') {
    nfcForm.value.container_id = enabledContainers.value[0]?.id ?? null;
    nfcForm.value.volume_ml = enabledContainers.value[0]?.capacity_ml ?? nfcForm.value.volume_ml;
    return;
  }

  nfcForm.value.container_id = null;
}

async function createNfcTag() {
  if (!validateNfcForm()) {
    return;
  }

  const success = await runMutation('create-nfc-tag', async () => {
    const payload = {
      ...nfcForm.value,
      quick_action_id: nfcUsesQuickAction.value ? (nfcForm.value.quick_action_id || null) : null,
      volume_ml: nfcUsesDirectVolume.value ? nfcForm.value.volume_ml : null,
      drink_type_id: nfcUsesQuickAction.value ? null : nfcForm.value.drink_type_id,
      container_id: nfcUsesContainer.value ? nfcForm.value.container_id : null,
      custom_url: nfcForm.value.mode === 'custom_url_redirect' || nfcForm.value.action_type === 'custom_url'
        ? nfcForm.value.custom_url
        : null,
    };
    const response = await api.createNfcTag(payload);
    createdNfcTag.value = response.item;
    nfcTags.value = (await api.nfcTags()).items;
  }, {
    successMessage: 'NFC tag created.',
    onError: applyNfcApiValidation,
  });

  if (success) {
    clearFieldErrors(nfcErrors);
  }
}

async function toggleNfcTag(tag: NfcTag) {
  const enable = !flagValue(tag.is_enabled);
  await runMutation('toggle-nfc-tag', async () => {
    await api.updateNfcTag(tag.id, { is_enabled: enable ? 1 : 0 });
    nfcTags.value = (await api.nfcTags()).items;
  }, {
    successMessage: enable ? 'NFC tag turned on.' : 'NFC tag turned off.',
  });
}

async function deleteNfcTag(tag: NfcTag) {
  await runMutation('delete-nfc-tag', async () => {
    await api.deleteNfcTag(tag.id);
    if (createdNfcTag.value?.id === tag.id) {
      createdNfcTag.value = null;
    }
    nfcTags.value = (await api.nfcTags()).items;
  }, {
    successMessage: 'NFC tag deleted.',
  });
}

// Drink types may still be loading when this page opens.
watch(defaultDrinkTypeId, (id) => {
  nfcForm.value.drink_type_id = id;
});
</script>

<template>
  <SettingsCard title="NFC tags" description="Log a drink by tapping a tag with your phone.">
    <form class="space-y-3" @submit.prevent="createNfcTag">
      <input v-model="nfcForm.label" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" type="text" aria-label="NFC label">
      <div class="grid grid-cols-2 gap-3">
        <select v-model="nfcForm.mode" class="tap rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="NFC mode">
          <option v-for="(mode, value) in NFC_MODES" :key="value" :value="value">{{ mode.label }}</option>
        </select>
        <select
          v-model="nfcForm.action_type"
          :aria-invalid="nfcErrors.action_type ? 'true' : 'false'"
          :disabled="isSaving"
          class="tap rounded-lg border bg-white px-3 dark:bg-slate-950"
          :class="nfcErrors.action_type ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
          aria-label="NFC action"
        >
          <option v-for="(label, value) in NFC_ACTIONS" :key="value" :value="value">{{ label }}</option>
        </select>
      </div>
      <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ nfcForm.action_type === 'custom_url' ? NFC_MODES.custom_url_redirect.hint : NFC_MODES[nfcForm.mode].hint }}</p>
      <p v-if="nfcErrors.action_type" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.action_type }}</p>
      <SegmentedControl v-if="nfcForm.action_type === 'log_intake'" :model-value="nfcInputMode" :options="NFC_INPUT_MODES" :disabled="isSaving" label="Amount from" @update:model-value="setNfcInputMode" />
      <p v-if="nfcUsesDirectVolume && nfcForm.action_type === 'log_intake'" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">Log a fixed amount.</p>
      <select v-if="nfcUsesQuickAction && nfcForm.action_type === 'log_intake'" v-model.number="nfcForm.quick_action_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Quick action">
        <option v-for="action in volumeQuickActions" :key="action.id" :value="action.id">{{ action.label }} · {{ quickActionSubtitle(action) }}</option>
      </select>
      <p v-if="nfcUsesQuickAction && nfcForm.action_type === 'log_intake'" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        Use a saved quick action.
      </p>
      <input
        v-if="nfcUsesDirectVolume && nfcForm.action_type === 'log_intake'"
        v-model.number="nfcForm.volume_ml"
        :aria-invalid="nfcErrors.volume_ml ? 'true' : 'false'"
        :disabled="isSaving"
        class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
        :class="nfcErrors.volume_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
        type="number"
        min="1"
        max="10000"
        aria-label="NFC volume"
      >
      <select v-if="(nfcUsesDirectVolume || nfcUsesContainer) && nfcForm.action_type === 'log_intake'" v-model.number="nfcForm.drink_type_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving || drinkTypesMissing" aria-label="NFC drink type">
        <option v-for="drink in drinkTypes" :key="drink.id" :value="drink.id">{{ drink.name }}</option>
      </select>
      <select v-if="nfcUsesContainer && nfcForm.action_type === 'log_intake' && enabledContainers.length > 0" v-model.number="nfcForm.container_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="NFC container">
        <option v-for="container in enabledContainers" :key="container.id" :value="container.id">{{ container.name }} · {{ container.capacity_ml }} ml</option>
      </select>
      <p v-if="nfcUsesContainer && nfcForm.action_type === 'log_intake' && enabledContainers.length === 0" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">No enabled containers yet.</p>
      <p v-if="nfcUsesContainer && nfcForm.action_type === 'log_intake'" class="rounded-lg bg-slate-50 px-3 py-3 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        Log one saved container.
      </p>
      <p v-if="nfcErrors.volume_ml" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.volume_ml }}</p>
      <p v-if="nfcErrors.container_id" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.container_id }}</p>
      <input
        v-if="nfcForm.mode === 'custom_url_redirect' || nfcForm.action_type === 'custom_url'"
        v-model="nfcForm.custom_url"
        :aria-invalid="nfcErrors.custom_url ? 'true' : 'false'"
        :disabled="isSaving"
        class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950"
        :class="nfcErrors.custom_url ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'"
        type="url"
        aria-label="Custom URL"
      >
      <p v-if="nfcErrors.custom_url" class="text-sm font-medium text-rose-700 dark:text-rose-300">{{ nfcErrors.custom_url }}</p>
      <button class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-ink px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 dark:bg-water" type="submit" :disabled="isSaving">
        <Plus class="h-5 w-5" />
        {{ isPending('create-nfc-tag') ? 'Creating…' : 'Create NFC tag' }}
      </button>
      <div v-if="createdNfcTag" class="rounded-lg bg-slate-50 p-3 text-sm font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200" role="status">
        <p class="text-slate-500 dark:text-slate-400">URL for "{{ createdNfcTag.label }}". Copy it now: it is shown only once and disappears when you change the form.</p>
        <p class="mt-1 break-all">{{ createdNfcTag.short_url }}</p>
      </div>
      <div class="space-y-2">
        <div v-for="tag in nfcTags" :key="tag.id" class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
          <div class="min-w-0 transition" :class="{ 'opacity-50 grayscale': !flagValue(tag.is_enabled) }">
            <p class="truncate font-bold">{{ tag.label }}</p>
            <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ nfcTagMeta(tag) }}</p>
            <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ NFC_MODES[tag.mode]?.label ?? tag.mode }} · {{ NFC_ACTIONS[tag.action_type] ?? tag.action_type }} · <span :class="flagValue(tag.is_enabled) ? 'text-mint' : ''">{{ flagValue(tag.is_enabled) ? 'On' : 'Off' }}</span></p>
            <p v-if="tagActionUnavailable(tag)" class="mt-1 text-xs font-semibold text-amber-700 dark:text-amber-300">Its quick action is off or deleted, so scanning shows an error.</p>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <ToggleSwitch :on="flagValue(tag.is_enabled)" :label="`${tag.label} enabled`" :disabled="isSaving" @toggle="toggleNfcTag(tag)" />
            <HoldButton class="tap inline-flex min-w-[84px] items-center justify-center gap-2 rounded-lg border border-rose-300 px-3 py-2 text-sm font-bold text-rose-700 dark:border-rose-800 dark:text-rose-300" :disabled="isSaving" @confirm="deleteNfcTag(tag)" :label="`Delete ${tag.label}`"><Trash2 class="h-4 w-4" /> Delete</HoldButton>
          </div>
        </div>
      </div>
    </form>
  </SettingsCard>
</template>
