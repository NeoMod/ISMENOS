<script setup lang="ts">
import type { Component } from 'vue';
import { Check } from 'lucide-vue-next';

/** `compact` shows only the icon on desktop until it is pointed at or focused. `done` swaps in a drawn check. */
withDefaults(defineProps<{ label: string; icon?: Component; tone?: 'primary' | 'accent' | 'quiet'; compact?: boolean; done?: boolean }>(), { icon: undefined, tone: 'primary' });
</script>

<template>
  <button class="sweep" :class="[`sweep-${tone}`, { 'sweep-compact': compact, 'sweep-done': done }]" type="button" :aria-label="label">
    <Check v-if="done" class="draw-check h-5 w-5 shrink-0" aria-hidden="true" />
    <component :is="icon" v-else-if="icon" class="h-5 w-5 shrink-0" aria-hidden="true" />
    <span class="sweep-label"><span>{{ label }}</span></span>
  </button>
</template>
