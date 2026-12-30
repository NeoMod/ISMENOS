<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Clock } from 'lucide-vue-next';
import AccordionField from './AccordionField.vue';

const props = defineProps<{ modelValue: string; label: string; open: boolean; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; toggle: [] }>();

// Positions are percentages of the face, measured from its centre.
const OUTER = 41;
const INNER = 26;
const pad = (value: number) => String(value).padStart(2, '0');

const part = ref<'hour' | 'minute'>('hour');
const face = ref<HTMLElement | null>(null);
const hour = computed(() => Number(props.modelValue.slice(0, 2)));
const minute = computed(() => Number(props.modelValue.slice(3, 5)));
const value = computed(() => (part.value === 'hour' ? hour.value : minute.value));

const place = (step: number, radius: number) => {
  const angle = (step / 12) * 2 * Math.PI;
  return { left: `${50 + Math.sin(angle) * radius}%`, top: `${50 - Math.cos(angle) * radius}%` };
};
// Like a 24-hour watch: 1 to 12 outside, 13 to 00 inside.
const isInner = (item: number) => item === 0 || item > 12;
const marks = computed(() => (part.value === 'hour'
  ? Array.from({ length: 24 }, (_, item) => ({ item, style: place(item % 12, isInner(item) ? INNER : OUTER), inner: isInner(item) }))
  : Array.from({ length: 12 }, (_, step) => ({ item: step * 5, style: place(step, OUTER), inner: false }))));
const hand = computed(() => ({
  height: `${part.value === 'hour' && isInner(hour.value) ? INNER : OUTER}%`,
  transform: `rotate(${part.value === 'hour' ? (hour.value % 12) * 30 : minute.value * 6}deg)`,
}));

watch(() => props.open, () => { part.value = 'hour'; });

function set(next: number) {
  emit('update:modelValue', part.value === 'hour' ? `${pad(next)}:${pad(minute.value)}` : `${pad(hour.value)}:${pad(next)}`);
}

let dragging = false;
let moved = false;
let from = { x: 0, y: 0 };

function pick(event: PointerEvent) {
  const box = face.value!.getBoundingClientRect();
  const x = event.clientX - box.left - box.width / 2;
  const y = event.clientY - box.top - box.height / 2;
  const turn = (Math.atan2(x, -y) / (2 * Math.PI) + 1) % 1;
  if (part.value === 'minute') {
    // A tap lands on the printed numbers; dragging reaches every minute.
    set(moved ? Math.round(turn * 60) % 60 : (Math.round(turn * 12) % 12) * 5);
    return;
  }
  const step = Math.round(turn * 12) % 12;
  const inner = Math.hypot(x, y) / box.width < (OUTER + INNER) / 200;
  set(inner ? (step === 0 ? 0 : step + 12) : step === 0 ? 12 : step);
}

function press(event: PointerEvent) {
  if (event.button !== 0) return;
  dragging = true;
  moved = false;
  from = { x: event.clientX, y: event.clientY };
  face.value!.setPointerCapture(event.pointerId);
  pick(event);
}

function drag(event: PointerEvent) {
  if (!dragging) return;
  moved ||= Math.hypot(event.clientX - from.x, event.clientY - from.y) > 6;
  if (moved) pick(event);
}

function release() {
  if (!dragging) return;
  dragging = false;
  part.value = 'minute';
}

/** Pointer presses are handled by the face; this is for keyboards and screen readers. */
function choose(event: MouseEvent, item: number) {
  if (event.detail !== 0) return;
  set(item);
}

function step(event: KeyboardEvent) {
  const by = { ArrowUp: 1, ArrowRight: 1, ArrowDown: -1, ArrowLeft: -1 }[event.key];
  if (!by) return;
  event.preventDefault();
  const size = part.value === 'hour' ? 24 : 60;
  set((value.value + by + size) % size);
}
</script>

<template>
  <AccordionField :label="label" :value="modelValue" :icon="Clock" :open="open" :disabled="disabled" @toggle="$emit('toggle')">
    <div @keydown="step">
      <div class="flex items-center justify-center gap-1 text-4xl font-black tabular-nums" role="group" :aria-label="`${label} time`">
        <button class="clock-part" type="button" :aria-label="`${label} hours, ${pad(hour)}`" :aria-pressed="part === 'hour'" @click="part = 'hour'">{{ pad(hour) }}</button>
        <span aria-hidden="true">:</span>
        <button class="clock-part" type="button" :aria-label="`${label} minutes, ${pad(minute)}`" :aria-pressed="part === 'minute'" @click="part = 'minute'">{{ pad(minute) }}</button>
      </div>
      <div ref="face" class="clock-face" @pointerdown="press" @pointermove="drag" @pointerup="release" @pointercancel="dragging = false">
        <span class="clock-hand" :style="hand" aria-hidden="true" />
        <button v-for="mark in marks" :key="`${part}-${mark.item}`" class="clock-mark" :class="{ 'clock-mark-inner': mark.inner }" type="button" :style="mark.style" :aria-label="`${label} ${part} ${pad(mark.item)}`" :aria-pressed="mark.item === value" @click="choose($event, mark.item)">{{ pad(mark.item) }}</button>
      </div>
    </div>
  </AccordionField>
</template>
