<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { ArrowRight, ChevronDown, History } from 'lucide-vue-next';
import { formatTime } from '../format';
import { eventIcon } from '../icons';
import { goTo } from '../nav';
import { eventMeta, formatVolume, today } from '../store';

const HIDE_AFTER_MS = 12000;
const open = ref(false);
const events = computed(() => today.value.events.filter((event) => event.volume_ml > 0 && !event.undone_at).slice(0, 5));
const nameOf = (event: (typeof events.value)[number]) => event.quick_action_label || event.drink_type_name || 'Water';
let timer = 0;

/** The list folds away by itself once nobody is pointing at it or using it. */
function hideLater() {
  window.clearTimeout(timer);
  if (open.value) timer = window.setTimeout(() => { open.value = false; }, HIDE_AFTER_MS);
}

function stay() {
  window.clearTimeout(timer);
}

function toggle() {
  open.value = !open.value;
  hideLater();
}

onBeforeUnmount(stay);
</script>

<template>
  <div class="overflow-hidden rounded-[28px] border border-slate-200 bg-white shadow-calm dark:border-slate-800 dark:bg-slate-900" @pointerenter="$event.pointerType === 'mouse' && stay()" @pointerleave="hideLater" @touchend.passive="hideLater" @focusin="stay" @focusout="hideLater">
    <button class="flex w-full items-center gap-4 p-4 text-left" type="button" :aria-expanded="open" @click="toggle">
      <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-sky-100 text-water transition-colors dark:bg-sky-950" :class="{ '!bg-water !text-white': open }"><History class="h-6 w-6" aria-hidden="true" /></span>
      <span class="min-w-0 flex-1">
        <span class="block text-lg font-extrabold">Recent</span>
        <span class="block truncate text-sm font-medium text-slate-500 dark:text-slate-400">{{ events.length ? `${nameOf(events[0])}, ${formatVolume(events[0].volume_ml)} at ${formatTime(events[0])}` : 'Nothing logged yet today' }}</span>
      </span>
      <ChevronDown class="h-5 w-5 shrink-0 text-slate-500 transition-transform duration-300 dark:text-slate-400" :class="{ 'rotate-180': open }" aria-hidden="true" />
    </button>
    <Transition name="unfold">
      <div v-if="open" class="grid grid-rows-[1fr]">
        <div class="min-h-0 overflow-hidden">
          <ul class="space-y-2 px-4">
            <li v-for="(event, index) in events" :key="event.id" class="recent-row flex items-center gap-3 rounded-2xl bg-slate-50 px-3 py-2.5 dark:bg-slate-800" :style="{ '--i': index }">
              <component :is="eventIcon(event)" class="h-6 w-6 shrink-0 text-water" aria-hidden="true" />
              <div class="min-w-0 flex-1">
                <p class="truncate font-bold">{{ nameOf(event) }}</p>
                <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ formatTime(event) }} · {{ eventMeta(event) }}</p>
              </div>
              <span class="shrink-0 font-extrabold text-water">{{ formatVolume(event.volume_ml) }}</span>
            </li>
          </ul>
          <button class="tap mx-4 my-2 inline-flex items-center gap-2 rounded-lg text-sm font-bold text-water" type="button" @click="goTo('history')">All history <ArrowRight class="h-4 w-4" aria-hidden="true" /></button>
        </div>
      </div>
    </Transition>
  </div>
</template>
