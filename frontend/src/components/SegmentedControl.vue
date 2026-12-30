<script setup lang="ts" generic="T extends string | number">
import { computed } from 'vue';

const props = defineProps<{ modelValue: T; options: { value: T; label: string }[]; label: string; disabled?: boolean }>();
defineEmits<{ 'update:modelValue': [value: T] }>();

const index = computed(() => Math.max(props.options.findIndex((option) => option.value === props.modelValue), 0));
</script>

<template>
  <div class="rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="group" :aria-label="label">
    <div class="relative grid auto-cols-fr grid-flow-col">
      <span class="pill rounded-lg" :style="{ width: `${100 / options.length}%`, transform: `translateX(${index * 100}%)` }" aria-hidden="true" />
      <button
        v-for="option in options"
        :key="option.value"
        class="tap relative rounded-lg px-2 text-sm font-bold"
        :class="option.value === modelValue ? 'text-white' : 'text-slate-600 dark:text-slate-300'"
        type="button"
        :aria-pressed="option.value === modelValue"
        :disabled="disabled"
        @click="$emit('update:modelValue', option.value)"
      >
        {{ option.label }}
      </button>
    </div>
  </div>
</template>
