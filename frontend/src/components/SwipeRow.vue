<script setup lang="ts">
import { computed, ref } from 'vue';
import { Lock, Trash2 } from 'lucide-vue-next';

/** Touch only: swipe left past halfway to delete. Mouse and keyboard users get the row's own delete button. */
const props = defineProps<{ remove: () => Promise<unknown>; locked?: string; disabled?: boolean }>();

const TRIGGER = 0.5;
const root = ref<HTMLElement | null>(null);
const shift = ref(0);
const dragging = ref(false);
let start: { x: number; y: number } | null = null;

const width = () => root.value?.offsetWidth || 1;
const armed = computed(() => !props.locked && -shift.value > width() * TRIGGER);

function begin(event: PointerEvent) {
  if (event.pointerType !== 'mouse' && !props.disabled) {
    start = { x: event.clientX, y: event.clientY };
  }
}

function move(event: PointerEvent) {
  if (!start) return;
  const x = event.clientX - start.x;

  if (!dragging.value) {
    if (Math.abs(x) < 10 || Math.abs(x) < Math.abs(event.clientY - start.y)) return;
    dragging.value = true;
    root.value?.setPointerCapture(event.pointerId);
  }

  // A locked row resists the pull, so it is clear that it cannot go.
  shift.value = Math.min(0, props.locked ? Math.max(x / 4, -72) : x);
}

function reset() {
  start = null;
  dragging.value = false;
  shift.value = 0;
}

async function end() {
  if (!armed.value) {
    reset();
    return;
  }

  start = null;
  dragging.value = false;
  shift.value = -width();
  try {
    await props.remove();
  } finally {
    // Still here when the delete was cancelled or failed.
    shift.value = 0;
  }
}
</script>

<template>
  <div
    ref="root"
    class="swipe-row relative touch-pan-y rounded-xl"
    :class="{ 'overflow-hidden': shift !== 0 }"
    @pointerdown="begin"
    @pointermove="move"
    @pointerup="end"
    @pointercancel="reset"
  >
    <div v-if="shift !== 0" class="absolute inset-0 flex items-center justify-end gap-2 px-5 text-sm font-bold text-white transition-colors" :class="locked ? 'bg-slate-500' : armed ? 'bg-rose-600' : 'bg-rose-400 dark:bg-rose-800'" aria-hidden="true">
      <component :is="locked ? Lock : Trash2" class="h-5 w-5 transition-transform" :class="{ 'scale-125': armed }" />
      <span v-if="!locked">{{ armed ? 'Release to delete' : 'Delete' }}</span>
    </div>
    <div class="relative rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800" :class="{ 'transition-transform duration-300 ease-out': !dragging }" :style="shift ? { transform: `translateX(${shift}px)` } : undefined">
      <slot />
    </div>
  </div>
</template>
