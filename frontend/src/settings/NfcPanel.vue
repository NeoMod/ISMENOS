<script setup lang="ts">
import { computed, ref, watch, type Component } from 'vue';
import { Droplet, GlassWater, Plus, Info, RefreshCw, Trash2, Zap } from 'lucide-vue-next';
import { api, toApiError, type NfcTag } from '../api';
import { clearFieldErrors, errorDetail, flagValue, setFieldError, type FieldErrors } from '../forms';
import { activeQuickActions, createdNfcTag, defaultDrinkTypeId, drinkTypeName, drinkTypes, drinkTypesMissing, enabledContainers, findContainer, findQuickAction, formatVolume, isPending, isSaving, nfcTags, quickActionSubtitle, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';
import CarouselSelect from '../components/CarouselSelect.vue';
import BaseDialog from '../components/BaseDialog.vue';
import SweepButton from '../components/SweepButton.vue';
import NewTagPanel from './NewTagPanel.vue';
import SwipeRow from '../components/SwipeRow.vue';
import HoldButton from '../components/HoldButton.vue';
import ToggleSwitch from '../components/ToggleSwitch.vue';

type NfcInputMode = 'volume' | 'container' | 'quick-action';
const NFC_INPUT_MODES: { value: NfcInputMode; label: string; hint: string; icon: Component }[] = [
  { value: 'volume', label: 'Direct', hint: 'Log a fixed amount.', icon: Droplet },
  { value: 'container', label: 'Container', hint: 'Log one saved container.', icon: GlassWater },
  { value: 'quick-action', label: 'Quick', hint: 'Use a saved quick action.', icon: Zap },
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

const infoOpen = ref(false);
const created = ref(false);
let createdTimer = 0;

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
    created.value = true;
    window.clearTimeout(createdTimer);
    createdTimer = window.setTimeout(() => { created.value = false; }, 1800);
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

async function replaceAddress(tag: NfcTag) {
  await runMutation('replace-nfc-address', async () => {
    createdNfcTag.value = (await api.replaceNfcAddress(tag.id)).item;
  }, {
    successMessage: `New address for ${tag.label}. The old one no longer works.`,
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
  <SettingsCard title="NFC tags" description="Log a drink by tapping a tag with your phone." split>
    <template #actions>
      <button class="-mr-2 -mt-2 grid h-11 w-11 shrink-0 place-items-center rounded-full text-water transition hover:bg-sky-100 dark:hover:bg-slate-800" type="button" aria-label="About tag addresses" aria-haspopup="dialog" @click="infoOpen = true"><Info class="h-6 w-6" aria-hidden="true" /></button>
      <BaseDialog v-if="infoOpen" title="Tag addresses" @close="infoOpen = false">
        <p class="text-sm font-medium">An address works like a password, so for your safety it is shown only once.</p>
        <p class="mt-3 text-sm font-medium">Lost it? Hold <RefreshCw class="inline h-4 w-4" aria-label="New address" /> next to the tag to get a new one, then rewrite the tag: the old address stops working.</p>
        <SweepButton class="mt-5 w-full" label="Got it" @click="infoOpen = false" />
      </BaseDialog>
    </template>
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
      <CarouselSelect v-if="nfcForm.action_type === 'log_intake'" :model-value="nfcInputMode" :options="NFC_INPUT_MODES" :disabled="isSaving" label="Amount from" @update:model-value="setNfcInputMode" />
      <select v-if="nfcUsesQuickAction && nfcForm.action_type === 'log_intake'" v-model.number="nfcForm.quick_action_id" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-950" :disabled="isSaving" aria-label="Quick action">
        <option v-for="action in volumeQuickActions" :key="action.id" :value="action.id">{{ action.label }} · {{ quickActionSubtitle(action) }}</option>
      </select>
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
      <SweepButton class="w-full" type="submit" :icon="Plus" :label="created ? 'Created' : isPending('create-nfc-tag') ? 'Creating…' : 'Create NFC tag'" :done="created" :disabled="isSaving || created" />
    </form>
    <Teleport to="body">
      <Transition name="reveal">
        <NewTagPanel v-if="createdNfcTag" :key="createdNfcTag.short_url" :tag="createdNfcTag" @close="createdNfcTag = null" />
      </Transition>
    </Teleport>
      <div class="row-list">
        <p v-if="!nfcTags.length" class="rounded-xl bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">No tags yet.</p>
        <p v-else class="touch-only text-xs font-semibold text-slate-500 dark:text-slate-400">Swipe a row left to delete it.</p>
        <SwipeRow v-for="tag in nfcTags" :key="tag.id" :remove="() => deleteNfcTag(tag)" :disabled="isSaving">
          <div class="flex items-center justify-between gap-3">
          <div class="min-w-0 transition" :class="{ 'opacity-50 grayscale': !flagValue(tag.is_enabled) }">
            <p class="truncate font-bold">{{ tag.label }}</p>
            <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ nfcTagMeta(tag) }}</p>
            <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ NFC_MODES[tag.mode]?.label ?? tag.mode }} · {{ NFC_ACTIONS[tag.action_type] ?? tag.action_type }} · <span :class="flagValue(tag.is_enabled) ? 'text-mint' : ''">{{ flagValue(tag.is_enabled) ? 'On' : 'Off' }}</span></p>
            <p v-if="tagActionUnavailable(tag)" class="mt-1 text-xs font-semibold text-amber-700 dark:text-amber-300">Its quick action is off or deleted, so scanning shows an error.</p>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <ToggleSwitch :on="flagValue(tag.is_enabled)" :label="`${tag.label} enabled`" :disabled="isSaving" @toggle="toggleNfcTag(tag)" />
            <HoldButton icon tone="water" tip="Hold for a new address" :label="`New address for ${tag.label}`" :disabled="isSaving" @confirm="replaceAddress(tag)"><RefreshCw class="h-5 w-5" aria-hidden="true" /></HoldButton>
            <HoldButton icon class="mouse-only" :label="`Delete ${tag.label}`" :disabled="isSaving" @confirm="deleteNfcTag(tag)"><Trash2 class="h-5 w-5" aria-hidden="true" /></HoldButton>
          </div>
          </div>
        </SwipeRow>
      </div>
  </SettingsCard>
</template>
