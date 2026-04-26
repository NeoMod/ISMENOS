<script setup lang="ts">
type ToastTone = 'success' | 'error' | 'info';
type ToastItem = {
  id: number;
  tone: ToastTone;
  message: string;
};

defineProps<{
  toasts: ToastItem[];
}>();

defineEmits<{
  dismiss: [id: number];
}>();

function toneClasses(tone: ToastTone): string {
  if (tone === 'success') {
    return 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100';
  }

  if (tone === 'error') {
    return 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100';
  }

  return 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-100';
}
</script>

<template>
  <div class="pointer-events-none fixed inset-x-0 top-4 z-30 px-4">
    <div class="mx-auto flex w-full max-w-[480px] flex-col gap-2">
      <div
        v-for="toast in toasts"
        :key="toast.id"
        :class="toneClasses(toast.tone)"
        class="pointer-events-auto flex items-start justify-between gap-3 rounded-lg border px-4 py-3 text-sm font-medium shadow-calm"
        role="alert"
        aria-live="polite"
      >
        <p>{{ toast.message }}</p>
        <button
          class="rounded-md px-2 py-1 text-xs font-bold opacity-70 transition hover:opacity-100"
          type="button"
          @click="$emit('dismiss', toast.id)"
        >
          Dismiss
        </button>
      </div>
    </div>
  </div>
</template>
