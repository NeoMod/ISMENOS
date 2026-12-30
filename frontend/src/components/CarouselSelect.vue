<script setup lang="ts" generic="T extends string | number">
import { computed, ref, type Component } from 'vue';

type Option = { value: T; label: string; hint: string; icon?: Component };

const props = defineProps<{ modelValue: T; options: Option[]; label: string; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: T] }>();

const hovered = ref<T | null>(null);
const index = computed(() => Math.max(props.options.findIndex((option) => option.value === props.modelValue), 0));
const explained = computed(() => Math.max(props.options.findIndex((option) => option.value === (hovered.value ?? props.modelValue)), 0));
let startX: number | null = null;

/** Steps from the middle; three or more options form a ring, so there is always a neighbour on both sides. */
function offset(position: number) {
  const steps = position - index.value;
  const count = props.options.length;
  if (count < 3 || Math.abs(steps) <= count / 2) return steps;
  return steps > 0 ? steps - count : steps + count;
}

function itemStyle(position: number) {
  const steps = offset(position);
  return {
    transform: `translateX(calc(-50% + ${steps * 92}%)) scale(${steps === 0 ? 1 : 0.92}) rotateY(${steps * -14}deg)`,
    zIndex: 10 - Math.abs(steps),
  };
}

function swipe(event: PointerEvent) {
  if (startX === null) return;
  const distance = event.clientX - startX;
  startX = null;
  if (Math.abs(distance) < 30 || props.disabled) return;

  const direction = distance < 0 ? 1 : -1;
  const next = props.options.findIndex((_, position) => offset(position) === direction);
  if (next >= 0) emit('update:modelValue', props.options[next].value);
}
</script>

<template>
  <div role="group" :aria-label="label">
    <div
      class="relative h-24 touch-pan-y sm:h-20 overflow-hidden rounded-2xl bg-slate-100 [perspective:1000px] dark:bg-slate-800"
      @pointerdown="startX = $event.pointerType === 'mouse' ? null : $event.clientX"
      @pointerup="swipe"
      @pointercancel="startX = null"
    >
      <button
        v-for="(option, position) in options"
        :key="option.value"
        class="carousel-item absolute left-1/2 top-2 flex h-20 w-[36%] max-w-[13rem] flex-col items-center justify-center gap-1 rounded-xl px-1 text-[15px] font-bold leading-tight sm:h-16 sm:flex-row sm:gap-2 sm:text-base"
        :class="position === index ? 'bg-water text-white shadow-lg' : 'bg-white text-slate-700 dark:bg-slate-700 dark:text-slate-100'"
        :style="itemStyle(position)"
        type="button"
        :aria-pressed="position === index"
        :disabled="disabled"
        @click="$emit('update:modelValue', option.value)"
        @pointerenter="hovered = $event.pointerType === 'mouse' ? option.value : null"
        @pointerleave="hovered = null"
        @focus="hovered = option.value"
        @blur="hovered = null"
      >
        <component :is="option.icon" v-if="option.icon" class="h-6 w-6 shrink-0 sm:h-5 sm:w-5" aria-hidden="true" />
        {{ option.label }}
      </button>
    </div>
    <div class="carousel-tip" :style="{ '--arrow': `calc(50% + ${offset(explained)} * min(33%, 12rem))` }" aria-live="polite">
      {{ options[explained].hint }}
    </div>
  </div>
</template>
