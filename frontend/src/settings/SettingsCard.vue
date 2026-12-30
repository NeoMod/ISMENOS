<script setup lang="ts">
/** `split`: the card's two children (form and list) sit side by side when there is room. */
defineProps<{ title: string; description: string; split?: boolean }>();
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
    <div :class="{ 'space-y-6 xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,1.618fr)] xl:items-start xl:gap-8 xl:space-y-0': split }"><slot /></div>
  </section>
</template>
