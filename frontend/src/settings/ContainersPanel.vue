<script setup lang="ts">
import { ref } from 'vue';
import { Pencil, Plus, Save, Trash2, X } from 'lucide-vue-next';
import { api, toApiError, type Container } from '../api';
import { focusField } from '../dom';
import { clearFieldError, clearFieldErrors, errorDetail, flagValue, parseOptionalMl, setFieldError, textValue, type FieldErrors } from '../forms';
import { containerIcon } from '../icons';
import { containers, isPending, isSaving, runMutation } from '../store';
import SettingsCard from './SettingsCard.vue';
import FillButton from '../components/FillButton.vue';
import SweepButton from '../components/SweepButton.vue';
import SwipeRow from '../components/SwipeRow.vue';
import HoldButton from '../components/HoldButton.vue';

const containerErrors = ref<FieldErrors>({});

const containerForm = ref({
  id: null as number | null,
  name: '',
  capacity_ml: '250',
  is_enabled: true,
});

const containerCapacityInput = ref<HTMLInputElement | null>(null);
const containerNameInput = ref<HTMLInputElement | null>(null);

function validateContainerForm(): boolean {
  clearFieldErrors(containerErrors);

  if (containerForm.value.name.trim() === '') {
    setFieldError(containerErrors, 'name', 'Container name is required.');
  }

  const capacityText = textValue(containerForm.value.capacity_ml).trim();
  const capacity = parseOptionalMl(containerForm.value.capacity_ml);
  if (capacityText !== '' && (capacity === null || capacity < 1 || capacity > 10000)) {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity must be blank or between 1 and 10000 ml.');
  }

  if (containerForm.value.is_enabled && capacityText === '') {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity is required before enabling a container.');
  }

  return Object.keys(containerErrors.value).length === 0;
}

function validateContainerCapacityField() {
  const capacityText = textValue(containerForm.value.capacity_ml).trim();
  const capacity = parseOptionalMl(containerForm.value.capacity_ml);

  if (capacityText === '') {
    if (containerForm.value.is_enabled) {
      setFieldError(containerErrors, 'capacity_ml', 'Capacity is required before enabling a container.');
    } else {
      clearFieldError(containerErrors, 'capacity_ml');
    }
    return;
  }

  if (capacity === null || capacity < 1 || capacity > 10000) {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity must be blank or between 1 and 10000 ml.');
    return;
  }

  clearFieldError(containerErrors, 'capacity_ml');
}

function applyContainerApiValidation(caught: unknown): boolean {
  const error = toApiError(caught);
  if (error.kind !== 'validation') {
    return false;
  }

  const detail = errorDetail(caught);
  if (detail.includes('name')) {
    setFieldError(containerErrors, 'name', 'Container name is required.');
    return true;
  }

  if (detail.includes('capacity_ml')) {
    setFieldError(containerErrors, 'capacity_ml', 'Capacity is required before enabling a container.');
    return true;
  }

  return false;
}

const formOpen = ref(false);

function resetContainerForm() {
  formOpen.value = false;
  containerForm.value = {
    id: null,
    name: '',
    capacity_ml: '250',
    is_enabled: true,
  };
  clearFieldErrors(containerErrors);
}

function openNewContainerForm() {
  resetContainerForm();
  formOpen.value = true;
  focusField(containerNameInput);
}

function editContainer(container: Container) {
  formOpen.value = true;
  containerForm.value = {
    id: container.id,
    name: container.name,
    capacity_ml: container.capacity_ml === null ? '' : String(container.capacity_ml),
    is_enabled: flagValue(container.is_enabled),
  };
  clearFieldErrors(containerErrors);
  focusField(containerCapacityInput);
}

async function saveContainer() {
  if (!validateContainerForm()) {
    return;
  }

  const editingId = containerForm.value.id;
  const capacityText = textValue(containerForm.value.capacity_ml).trim();
  const payload = {
    name: containerForm.value.name.trim(),
    capacity_ml: capacityText === '' ? null : parseOptionalMl(containerForm.value.capacity_ml),
    is_enabled: containerForm.value.is_enabled,
    sort_order: editingId ? undefined : ((containers.value.length + 1) * 10),
  };

  const success = await runMutation(editingId ? 'update-container' : 'create-container', async () => {
    if (editingId) {
      await api.updateContainer(editingId, payload);
    } else {
      await api.createContainer(payload);
    }

    containers.value = (await api.containers()).items;
  }, {
    successMessage: editingId ? 'Container saved.' : 'Container created.',
    onError: applyContainerApiValidation,
  });

  if (success) {
    resetContainerForm();
  }
}

async function deleteContainer(container: Container) {
  const success = await runMutation('delete-container', async () => {
    await api.deleteContainer(container.id);
    containers.value = (await api.containers()).items;
  }, {
    successMessage: 'Container deleted.',
  });

  if (success && containerForm.value.id === container.id) {
    resetContainerForm();
  }
}

resetContainerForm();
</script>

<template>
  <SettingsCard title="Containers" description="Glasses and bottles you drink from." :split="formOpen">
    <template #actions>
      <SweepButton v-if="!formOpen" compact tone="accent" label="New container" :icon="Plus" :disabled="isSaving" @click="openNewContainerForm" />
    </template>
      <Transition name="form">
      <form v-if="formOpen" class="space-y-3" @submit.prevent="saveContainer">
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Name</span>
          <input ref="containerNameInput" v-model="containerForm.name" :aria-invalid="containerErrors.name ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="containerErrors.name ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text">
          <p v-if="containerErrors.name" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ containerErrors.name }}</p>
        </label>
        <label class="block">
          <span class="mb-1 block text-sm font-semibold text-slate-600 dark:text-slate-300">Capacity</span>
          <input ref="containerCapacityInput" v-model="containerForm.capacity_ml" :aria-invalid="containerErrors.capacity_ml ? 'true' : 'false'" :disabled="isSaving" class="tap w-full rounded-lg border bg-white px-3 dark:bg-slate-950" :class="containerErrors.capacity_ml ? 'border-rose-400 dark:border-rose-700' : 'border-slate-300 dark:border-slate-700'" type="text" inputmode="numeric" pattern="[0-9]*" aria-label="Container capacity" @blur="validateContainerCapacityField">
          <p v-if="containerErrors.capacity_ml" class="mt-1 text-sm font-medium text-rose-700 dark:text-rose-300">{{ containerErrors.capacity_ml }}</p>
        </label>
        <label class="flex items-center gap-3 rounded-lg bg-slate-50 px-3 py-3 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
          <input v-model="containerForm.is_enabled" :disabled="isSaving" class="h-4 w-4" type="checkbox">
          Enabled
        </label>
        <div class="grid grid-cols-2 gap-3">
          <SweepButton type="submit" :icon="Save" :label="isPending(containerForm.id ? 'update-container' : 'create-container') ? 'Saving…' : (containerForm.id ? 'Save' : 'Create')" :disabled="isSaving" />
          <SweepButton tone="quiet" label="Cancel" :icon="X" :disabled="isSaving" @click="resetContainerForm" />
        </div>
      </form>
      </Transition>
      <div class="row-list" :class="{ 'row-list-wide': !formOpen }">
      <p class="touch-only text-xs font-semibold text-slate-500 dark:text-slate-400">Swipe a row left to delete it.</p>
      <SwipeRow v-for="container in containers" :key="container.id" :remove="() => deleteContainer(container)" :disabled="isSaving">
        <div class="flex items-start justify-between gap-3">
          <div class="flex min-w-0 gap-3">
            <component :is="containerIcon(container.name, container.capacity_ml)" class="mt-0.5 h-6 w-6 shrink-0 text-water" aria-hidden="true" />
            <div class="min-w-0">
              <p class="font-bold">{{ container.name }}</p>
              <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ container.capacity_ml ? `${container.capacity_ml} ml` : 'No capacity set' }}</p>
              <p class="mt-1 text-xs font-semibold" :class="flagValue(container.is_enabled) ? 'text-water' : 'text-slate-500 dark:text-slate-400'">{{ flagValue(container.is_enabled) ? 'Enabled' : 'Disabled' }}</p>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <FillButton :label="`Edit ${container.name}`" tip="Edit" :disabled="isSaving" @click="editContainer(container)"><Pencil class="h-5 w-5" aria-hidden="true" /></FillButton>
            <HoldButton icon class="mouse-only" :label="`Delete ${container.name}`" :disabled="isSaving" @confirm="deleteContainer(container)"><Trash2 class="h-5 w-5" aria-hidden="true" /></HoldButton>
          </div>
        </div>
      </SwipeRow>
    </div>
  </SettingsCard>
</template>
