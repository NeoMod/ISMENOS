<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';

const props = defineProps<{ percent: number }>();
const TOP = 8;
const BOTTOM = 236;
// Starts empty so the water visibly rises on load, and again after every drink.
const level = ref(BOTTOM);
const rise = () => {
  level.value = BOTTOM - (BOTTOM - TOP) * Math.min(Math.max(props.percent, 0), 100) / 100;
};

onMounted(() => window.requestAnimationFrame(() => window.requestAnimationFrame(rise)));
watch(() => props.percent, rise);
</script>

<template>
  <div class="water-card relative mx-auto aspect-[200/244] w-full max-w-[250px] lg:max-w-[330px]">
    <svg class="absolute inset-0 h-full w-full" viewBox="0 0 200 244" aria-hidden="true">
      <defs>
        <clipPath id="drop-shape"><path d="M100 8C118 54 184 96 184 152A84 84 0 0 1 16 152C16 96 82 54 100 8Z" /></clipPath>
        <linearGradient id="drop-water" x1="0" x2="0" y1="0" y2="1">
          <stop offset="0" class="drop-water-top" />
          <stop offset="1" class="drop-water-bottom" />
        </linearGradient>
      </defs>
      <g clip-path="url(#drop-shape)">
        <rect width="200" height="244" class="drop-glass" />
        <g class="drop-level" :style="{ transform: `translateY(${level}px)` }">
          <path class="drop-wave drop-wave-back" d="M0 0Q25 -9 50 0T100 0T150 0T200 0T250 0T300 0T350 0T400 0V260H0Z" />
          <path class="drop-wave" fill="url(#drop-water)" d="M0 4Q25 -5 50 4T100 4T150 4T200 4T250 4T300 4T350 4T400 4V260H0Z" />
        </g>
        <path class="drop-shine" d="M42 158C42 126 62 100 80 78" />
      </g>
      <path class="drop-edge" d="M100 8C118 54 184 96 184 152A84 84 0 0 1 16 152C16 96 82 54 100 8Z" />
    </svg>
    <div class="absolute inset-x-0 top-[50%] px-8 text-center"><slot /></div>
  </div>
</template>
