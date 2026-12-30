<script setup lang="ts">
defineProps<{ on: boolean; label: string; disabled?: boolean }>();
defineEmits<{ toggle: [] }>();
</script>

<template>
  <button class="tap group/switch inline-flex shrink-0 items-center justify-center px-1 disabled:cursor-not-allowed" type="button" role="switch" :aria-checked="on" :aria-label="label" :disabled="disabled" @click="$emit('toggle')">
    <span class="flex h-7 w-12 items-center rounded-full p-1 transition-colors duration-200 motion-reduce:transition-none" :class="on ? 'bg-mint' : 'bg-slate-300 dark:bg-slate-600'">
      <span class="h-5 w-5 rounded-full bg-white shadow transition-all duration-200 ease-out group-active/switch:w-6 motion-reduce:transition-none" :class="on ? 'translate-x-5 group-active/switch:translate-x-4' : ''" />
    </span>
  </button>
</template>
