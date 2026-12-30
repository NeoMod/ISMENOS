<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Check } from 'lucide-vue-next';
import type { IntakeEvent } from '../api';
import { dayLabel, formatTime, isoDate } from '../format';
import { eventIcon } from '../icons';
import { eventMeta, formatVolume, history, historyLoading, historyRangeDays, loadHistory, loading } from '../store';
import RangePicker from '../components/RangePicker.vue';

const HISTORY_RANGE_OPTIONS = [{ value: 7, hint: 'One week' }, { value: 14, hint: 'Two weeks' }, { value: 30, hint: 'About a month' }];
const events = computed(() => history.value.events.filter((item) => item.volume_ml > 0 && !item.undone_at));
const eventDays = computed(() => {
  const groups = new Map<string, IntakeEvent[]>();
  for (const event of events.value) {
    const date = isoDate(new Date(event.event_time.endsWith('Z') ? event.event_time : `${event.event_time}Z`));
    groups.set(date, [...(groups.get(date) ?? []), event]);
  }
  return [...groups].map(([date, items]) => ({ date, items }));
});
const wide = computed(() => historyRangeDays.value > 7);

// The browser does not say when a download ends, so the check means it was started.
const downloading = ref('');
let downloadTimers: number[] = [];
function animateDownload(format: string) {
  downloadTimers.forEach(window.clearTimeout);
  downloading.value = `${format}:busy`;
  downloadTimers = [window.setTimeout(() => { downloading.value = `${format}:done`; }, 900), window.setTimeout(() => { downloading.value = ''; }, 2600)];
}
onBeforeUnmount(() => downloadTimers.forEach(window.clearTimeout));
</script>

<template>
  <section class="space-y-4 lg:space-y-5">
    <div v-if="loading" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
      <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading history…</p>
      <div class="mt-4 space-y-3">
        <div class="h-12 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
        <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
        <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
      </div>
    </div>
    <template v-else>
      <div class="flex flex-wrap items-center gap-3">
        <RangePicker class="w-full justify-between sm:w-auto" :model-value="historyRangeDays" :options="HISTORY_RANGE_OPTIONS" :disabled="historyLoading" label="History range" @update:model-value="loadHistory($event)" />
        <div class="flex w-full gap-3 sm:ml-auto sm:w-auto">
          <a v-for="format in ['csv', 'json']" :key="format" class="download flex-1" :data-state="downloading.startsWith(format) ? downloading.split(':')[1] : undefined" :href="`/api/export.${format}`" @click="animateDownload(format)">
            <Check v-if="downloading === `${format}:done`" class="draw-check h-5 w-5 shrink-0" aria-hidden="true" />
            <svg v-else class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <g class="download-arrow"><path d="M12 3v12" /><path d="m7 10 5 5 5-5" /></g>
              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
            </svg>
            <span>{{ format.toUpperCase() }}</span>
          </a>
        </div>
      </div>

      <div class="space-y-4 transition-opacity lg:grid lg:items-start lg:gap-5 lg:space-y-0" :class="[historyLoading ? 'opacity-60' : '', wide ? 'lg:grid-cols-[minmax(0,1.618fr)_minmax(0,1fr)]' : 'lg:grid-cols-[minmax(0,1fr)_minmax(0,1.618fr)]']" :aria-busy="historyLoading">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm lg:p-5 dark:border-slate-800 dark:bg-slate-900">
          <h2 class="mb-2 text-lg font-extrabold">Daily</h2>
          <!-- Two columns read top to bottom, so the dates stay in order. -->
          <ul :class="{ 'lg:columns-2 lg:gap-8': wide }">
            <li v-for="(day, index) in history.days.slice().reverse()" :key="`${day.date}/${history.days.length}`" class="break-inside-avoid border-b border-slate-200 py-3 dark:border-slate-800">
              <div class="mb-2 flex items-center justify-between gap-3">
                <span class="font-bold">{{ dayLabel(day.date) }}</span>
                <span class="font-extrabold text-water">{{ formatVolume(day.effective_volume_ml) }}</span>
              </div>
              <div class="h-2 overflow-hidden rounded bg-slate-200 dark:bg-slate-700">
                <div class="bar-fill h-full rounded" :class="day.percent >= 100 ? 'bg-mint' : 'bg-water'" :style="{ width: `${Math.min(day.percent, 100)}%`, animationDelay: `${Math.min(index, 14) * 35}ms` }" />
              </div>
            </li>
          </ul>
          <p v-if="!history.days.length" class="py-4 text-sm font-medium text-slate-500 dark:text-slate-400">No history yet.</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm lg:p-5 dark:border-slate-800 dark:bg-slate-900">
          <h2 class="text-lg font-extrabold">Events</h2>
          <section v-for="group in eventDays" :key="group.date" class="mt-4">
            <h3 class="mb-2 flex items-baseline justify-between gap-3 text-sm font-bold text-slate-600 dark:text-slate-300">
              {{ dayLabel(group.date) }}
              <span class="font-semibold text-slate-500 dark:text-slate-400">{{ group.items.length === 1 ? '1 drink' : `${group.items.length} drinks` }}</span>
            </h3>
            <div class="grid gap-2 lg:grid-cols-[repeat(auto-fill,minmax(16rem,1fr))]">
              <div v-for="event in group.items" :key="event.id" class="flex items-center gap-3 rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <component :is="eventIcon(event)" class="h-6 w-6 shrink-0 text-water" aria-hidden="true" />
                <div class="min-w-0 flex-1">
                  <p class="truncate font-bold">{{ event.quick_action_label || event.drink_type_name || 'Water' }}</p>
                  <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ eventMeta(event) }}</p>
                  <p class="mt-1 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ formatTime(event) }} · {{ event.source }}</p>
                </div>
                <span class="shrink-0 font-extrabold text-water">{{ formatVolume(event.volume_ml) }}</span>
              </div>
            </div>
          </section>
          <p v-if="!events.length" class="mt-3 text-sm font-medium text-slate-500 dark:text-slate-400">No matching events in this range.</p>
        </div>
      </div>
    </template>
  </section>
</template>
