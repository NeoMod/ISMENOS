<script setup lang="ts">
const props = defineProps<{
  value: number;
  target: number;
  percent: number;
}>();

const radius = 88;
const circumference = 2 * Math.PI * radius;
</script>

<template>
  <div class="relative mx-auto grid h-[236px] w-[236px] place-items-center">
    <svg class="absolute inset-0 h-full w-full -rotate-90" viewBox="0 0 220 220" aria-hidden="true">
      <circle cx="110" cy="110" :r="radius" fill="none" stroke="currentColor" stroke-width="14" class="text-slate-200 dark:text-slate-800" />
      <circle
        cx="110"
        cy="110"
        :r="radius"
        fill="none"
        stroke="currentColor"
        stroke-linecap="round"
        stroke-width="14"
        class="text-water transition-all duration-500"
        :stroke-dasharray="circumference"
        :stroke-dashoffset="circumference - (circumference * Math.min(percent, 100)) / 100"
      />
    </svg>
    <div class="text-center">
      <div class="text-[56px] font-extrabold leading-none tracking-normal text-water">{{ value.toLocaleString() }}</div>
      <div class="mt-1 text-2xl font-bold text-water">ml</div>
      <div class="mt-2 text-base font-medium text-slate-700 dark:text-slate-300">{{ percent }}% of {{ target.toLocaleString() }} ml</div>
    </div>
  </div>
</template>
