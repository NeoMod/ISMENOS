<script setup lang="ts">
import type { Component } from 'vue';
import { CircleCheck, CircleX, TriangleAlert, X } from 'lucide-vue-next';
import type { ToastItem, ToastTone } from '../store';

defineProps<{ toasts: ToastItem[] }>();
defineEmits<{ dismiss: [id: number] }>();

const TONES: Record<ToastTone, { icon: Component; box: string; badge: string }> = {
  success: { icon: CircleCheck, box: 'border-emerald-300 bg-emerald-50/85 text-emerald-950 dark:border-emerald-700 dark:bg-emerald-950/85 dark:text-emerald-50', badge: 'bg-emerald-600' },
  error: { icon: CircleX, box: 'border-rose-300 bg-rose-50/85 text-rose-950 dark:border-rose-700 dark:bg-rose-950/85 dark:text-rose-50', badge: 'bg-rose-600' },
  warning: { icon: TriangleAlert, box: 'border-amber-300 bg-amber-50/85 text-amber-950 dark:border-amber-600 dark:bg-amber-950/85 dark:text-amber-50', badge: 'bg-amber-600' },
};
</script>

<template>
  <div class="pointer-events-none fixed inset-x-0 top-[max(1rem,env(safe-area-inset-top))] z-30 px-4">
    <TransitionGroup name="toast" tag="div" class="relative mx-auto flex w-full max-w-[440px] flex-col gap-2">
      <div
        v-for="toast in toasts"
        :key="toast.id"
        class="pointer-events-auto flex w-full items-center gap-3 rounded-2xl border p-3 text-sm font-semibold shadow-xl backdrop-blur-xl backdrop-saturate-150"
        :class="TONES[toast.tone].box"
        :role="toast.tone === 'success' ? 'status' : 'alert'"
      >
        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl text-white" :class="TONES[toast.tone].badge"><component :is="TONES[toast.tone].icon" class="h-6 w-6" aria-hidden="true" /></span>
        <p class="min-w-0 flex-1">{{ toast.message }}</p>
        <button class="grid h-10 w-10 shrink-0 place-items-center rounded-lg opacity-70 transition hover:opacity-100" type="button" aria-label="Dismiss" @click="$emit('dismiss', toast.id)"><X class="h-4 w-4" aria-hidden="true" /></button>
      </div>
    </TransitionGroup>
  </div>
</template>
