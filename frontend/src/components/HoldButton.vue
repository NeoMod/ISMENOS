<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import { showToast } from '../store';

const HOLD_MS = 900;
const TAP_MS = 300;

const props = defineProps<{ label: string; disabled?: boolean; icon?: boolean; tip?: string; tone?: 'water'; tappable?: boolean }>();
const emit = defineEmits<{ confirm: []; tap: [] }>();
const holding = ref(false);
let timer = 0;
let startedAt = 0;

function start() {
  if (props.disabled || holding.value) {
    return;
  }

  holding.value = true;
  startedAt = performance.now();
  timer = window.setTimeout(() => {
    holding.value = false;
    emit('confirm');
  }, HOLD_MS);
}

function release() {
  if (holding.value) {
    cancel();
    // Letting go later than a tap means a hold was abandoned, so neither action runs.
    if (props.tappable) {
      if (performance.now() - startedAt < TAP_MS) emit('tap');
      return;
    }
    showToast('warning', `Keep holding to confirm: ${props.label}.`, 2500);
  }
}

function cancel() {
  window.clearTimeout(timer);
  holding.value = false;
}

// Screen readers and voice control click without a pointer or key press, so they cannot hold.
function assistiveClick(event: MouseEvent) {
  if (props.tappable) {
    if (event.detail === 0 && !props.disabled) emit('tap');
    return;
  }
  if (event.detail === 0 && !props.disabled && window.confirm(`${props.label}?`)) {
    emit('confirm');
  }
}

onBeforeUnmount(cancel);
</script>

<template>
  <button
    :class="icon ? ['fill-btn fill-btn-danger select-none touch-manipulation', { 'fill-btn-water': tone === 'water' }] : 'relative select-none overflow-hidden'"
    :data-holding="holding"
    :style="{ '--hold': `${HOLD_MS}ms` }"
    type="button"
    :aria-label="label"
    :disabled="disabled"
    :title="icon ? undefined : 'Hold to confirm'"
    @pointerdown="$event.button === 0 && start()"
    @pointerup="release"
    @pointerleave="cancel"
    @pointercancel="cancel"
    @keydown.enter.space.prevent="!$event.repeat && start()"
    @keyup.enter.space.prevent="release"
    @blur="cancel"
    @contextmenu.prevent
    @click="assistiveClick"
  >
    <template v-if="icon">
      <span class="fill-clip" aria-hidden="true"><span class="fill" /></span>
      <span class="relative"><slot /></span>
      <span class="tip" aria-hidden="true"><slot name="tip">{{ tip ?? 'Hold to delete' }}</slot></span>
    </template>
    <template v-else>
    <span
      class="absolute inset-0 origin-left transition-transform"
      :class="[tone === 'water' ? 'bg-sky-400/40' : 'bg-rose-500/30', holding ? 'scale-x-100 ease-linear' : 'scale-x-0 ease-out']"
      :style="{ transitionDuration: holding ? `${HOLD_MS}ms` : '200ms' }"
      aria-hidden="true"
    />
    <span class="relative inline-flex items-center justify-center gap-2"><slot /></span>
    </template>
  </button>
</template>
