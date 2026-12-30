<script setup lang="ts">
defineProps<{ label: string; tip: string; disabled?: boolean }>();
</script>

<template>
  <button class="fill-btn" type="button" :aria-label="label" :disabled="disabled">
    <span class="fill-clip" aria-hidden="true"><span class="fill" /></span>
    <span class="relative"><slot /></span>
    <span class="tip" aria-hidden="true">{{ tip }}</span>
  </button>
</template>
