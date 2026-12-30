<script setup lang="ts">
import { computed } from 'vue';
import { Clock } from 'lucide-vue-next';
import AccordionField from './AccordionField.vue';

const props = defineProps<{ modelValue: string; label: string; open: boolean; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; toggle: [] }>();

const pad = (value: number) => String(value).padStart(2, '0');
const HOURS = Array.from({ length: 24 }, (_, hour) => pad(hour));
const hour = computed(() => props.modelValue.slice(0, 2));
const minute = computed(() => props.modelValue.slice(3, 5));
// Five-minute steps, plus the stored minute when it was set to something else through the API.
const minutes = computed(() => [...new Set([...Array.from({ length: 12 }, (_, step) => pad(step * 5)), minute.value])].sort());
</script>

<template>
  <AccordionField :label="label" :value="modelValue" :icon="Clock" :open="open" :disabled="disabled" @toggle="$emit('toggle')">
    <p class="mb-1 text-xs font-semibold text-slate-500 dark:text-slate-400">Hour</p>
    <div class="grid grid-cols-6 gap-1 sm:grid-cols-8">
      <button v-for="item in HOURS" :key="item" class="chip" type="button" :aria-label="`${label} hour ${item}`" :aria-pressed="item === hour" @click="emit('update:modelValue', `${item}:${minute}`)">{{ item }}</button>
    </div>
    <p class="mb-1 mt-3 text-xs font-semibold text-slate-500 dark:text-slate-400">Minute</p>
    <div class="grid grid-cols-6 gap-1">
      <button v-for="item in minutes" :key="item" class="chip" type="button" :aria-label="`${label} minute ${item}`" :aria-pressed="item === minute" @click="emit('update:modelValue', `${hour}:${item}`)">{{ item }}</button>
    </div>
  </AccordionField>
</template>
