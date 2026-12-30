<script setup lang="ts">
import { ref } from 'vue';
import { CalendarRange, ChevronDown } from 'lucide-vue-next';
import BaseDialog from './BaseDialog.vue';

const props = defineProps<{ modelValue: number; options: { value: number; hint: string }[]; label: string; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: number] }>();
const open = ref(false);
const draft = ref(props.modelValue);

function show() {
  draft.value = props.modelValue;
  open.value = true;
}

function apply(value: number) {
  if (!open.value) return;
  open.value = false;
  if (value !== props.modelValue) emit('update:modelValue', value);
}

// Arrow keys only move the choice (a click without a pointer has detail 0); Enter confirms it.
function pick(event: MouseEvent, value: number) {
  if (event.detail > 0) apply(value);
}
</script>

<template>
  <button class="tap inline-flex items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 font-bold shadow-calm transition hover:border-water disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900" type="button" aria-haspopup="dialog" :aria-label="`${label}: last ${modelValue} days`" :disabled="disabled" @click="show">
    <CalendarRange class="h-5 w-5 text-water" aria-hidden="true" />
    Last {{ modelValue }} days
    <ChevronDown class="h-4 w-4 text-slate-500 dark:text-slate-400" aria-hidden="true" />
  </button>
  <BaseDialog v-if="open" :title="label" @close="open = false">
    <div class="grid gap-2" role="radiogroup" :aria-label="label" @keydown.enter.prevent="apply(draft)">
      <label v-for="option in options" :key="option.value" class="radio-card" @click="pick($event, option.value)">
        <input v-model="draft" type="radio" :name="label" :value="option.value" :autofocus="option.value === modelValue">
        <span class="font-bold">{{ option.value }} days</span>
        <span class="ml-auto text-sm font-medium text-slate-600 dark:text-slate-300">{{ option.hint }}</span>
      </label>
    </div>
  </BaseDialog>
</template>
