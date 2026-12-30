<script setup lang="ts">
defineProps<{ title: string; description: string }>();
</script>

<template>
  <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm sm:p-5 dark:border-slate-800 dark:bg-slate-900" :aria-label="title">
    <header class="mb-4 flex items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-extrabold">{{ title }}</h2>
        <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ description }}</p>
      </div>
      <slot name="actions" />
    </header>
    <slot />
  </section>
</template>
