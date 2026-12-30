<script setup lang="ts">
import { computed, type Component } from 'vue';
import { goTo, type Tab } from '../nav';

const props = defineProps<{ tabs: { id: Tab; label: string; icon: Component }[]; active: Tab }>();
const index = computed(() => props.tabs.findIndex((tab) => tab.id === props.active));
</script>

<template>
  <nav class="phone-nav lg:hidden" aria-label="Main" :style="{ '--tab': index }">
    <div class="phone-nav-bar" aria-hidden="true">
      <div class="phone-nav-lane">
        <div class="phone-nav-slot phone-nav-notch">
          <svg viewBox="0 0 84 68" width="84" height="68"><path d="M0 0C11 0 13 5 17 13C22 26 31 33 42 33C53 33 62 26 67 13C71 5 73 0 84 0V68H0Z" /></svg>
        </div>
      </div>
    </div>
    <div class="phone-nav-lane" aria-hidden="true">
      <div class="phone-nav-slot">
        <!-- Keyed so the hop plays again on every change; the lane around it does the sideways travel. -->
        <svg :key="index" class="phone-nav-drop" viewBox="0 0 48 60" width="48" height="60">
          <path d="M24 5C27 13 43 22 43 37A19 19 0 0 1 5 37C5 22 21 13 24 5Z" />
        </svg>
      </div>
    </div>
    <div class="relative grid h-full grid-cols-4">
      <button v-for="tab in tabs" :key="tab.id" class="phone-nav-tab" type="button" :aria-current="tab.id === active ? 'page' : undefined" @click="goTo(tab.id)">
        <component :is="tab.icon" class="h-[22px] w-[22px]" aria-hidden="true" />
        <span>{{ tab.label }}</span>
      </button>
    </div>
  </nav>
</template>
