<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch, type Component } from 'vue';
import { goTo, type Tab } from '../nav';

const props = defineProps<{ tabs: { id: Tab; label: string; icon: Component }[]; active: Tab }>();
const index = computed(() => props.tabs.findIndex((tab) => tab.id === props.active));

const COMPACT_AFTER = 24;
const HIDE_AFTER = 160;
const size = ref<'full' | 'compact' | 'hidden'>('full');
let lastY = 0;
let travelled = 0;

/** Scrolling down first shrinks the bar, then hides it; any scroll up, or the top of the page, brings it back. */
function onScroll() {
  const y = Math.max(window.scrollY, 0);
  const step = y - lastY;
  lastY = y;
  if (step === 0) return;

  travelled = step > 0 ? Math.max(travelled, 0) + step : Math.min(travelled, 0) + step;
  if (y < COMPACT_AFTER || travelled < -8) size.value = 'full';
  else if (travelled > HIDE_AFTER) size.value = 'hidden';
  else if (travelled > COMPACT_AFTER && size.value === 'full') size.value = 'compact';
}

function showFull() {
  travelled = 0;
  size.value = 'full';
}

watch(() => props.active, showFull);
onMounted(() => window.addEventListener('scroll', onScroll, { passive: true }));
onBeforeUnmount(() => window.removeEventListener('scroll', onScroll));
</script>

<template>
  <nav class="phone-nav lg:hidden" aria-label="Main" :data-size="size" :style="{ '--tab': index }" @focusin="showFull">
    <div class="phone-nav-shadow" aria-hidden="true" />
    <div class="phone-nav-bar" aria-hidden="true" />
    <div class="phone-nav-lane" aria-hidden="true">
      <div class="phone-nav-slot">
        <!-- Keyed so the hop plays again on every change; the lane around it does the sideways travel. -->
        <svg :key="index" class="phone-nav-drop" viewBox="0 0 48 60" width="48" height="60">
          <path d="M24 5C27 13 43 22 43 37A19 19 0 0 1 5 37C5 22 21 13 24 5Z" />
        </svg>
      </div>
    </div>
    <div class="phone-nav-tabs">
      <button v-for="tab in tabs" :key="tab.id" class="phone-nav-tab" type="button" :aria-current="tab.id === active ? 'page' : undefined" @click="goTo(tab.id)">
        <component :is="tab.icon" class="h-[22px] w-[22px]" aria-hidden="true" />
        <span>{{ tab.label }}</span>
      </button>
    </div>
  </nav>
</template>
