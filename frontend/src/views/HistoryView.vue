<script setup lang="ts">
import { computed } from 'vue';
import { Download } from 'lucide-vue-next';
import type { IntakeEvent } from '../api';
import { dayLabel, formatTime, isoDate } from '../format';
import { eventMeta, formatVolume, history, historyLoading, historyRangeDays, loadHistory, loading } from '../store';
import SegmentedControl from '../components/SegmentedControl.vue';

const HISTORY_RANGE_OPTIONS = [{ value: 7, label: '7d' }, { value: 14, label: '14d' }, { value: 30, label: '30d' }];
const events = computed(() => history.value.events.filter((item) => item.volume_ml > 0 && !item.undone_at));
const eventDays = computed(() => {
  const groups = new Map<string, IntakeEvent[]>();
  for (const event of events.value) {
    const date = isoDate(new Date(event.event_time.endsWith('Z') ? event.event_time : `${event.event_time}Z`));
    groups.set(date, [...(groups.get(date) ?? []), event]);
  }
  return [...groups].map(([date, items]) => ({ date, items }));
});
const historyRangeLabel = computed(() => `${historyRangeDays.value} days`);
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
      <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-calm lg:pl-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex-1 lg:flex-none lg:pr-4">
          <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Range</p>
          <p class="text-base font-extrabold">{{ historyRangeLabel }}</p>
        </div>
        <SegmentedControl class="lg:w-72" :model-value="historyRangeDays" :options="HISTORY_RANGE_OPTIONS" :disabled="historyLoading" label="History range" @update:model-value="loadHistory($event)" />
        <div class="flex w-full gap-3 lg:ml-auto lg:w-auto">
          <a v-for="format in ['csv', 'json']" :key="format" class="tap flex flex-1 items-center justify-center gap-2 rounded-xl border border-slate-300 px-5 font-bold transition hover:border-water hover:text-water dark:border-slate-700" :href="`/api/export.${format}`">
            <Download class="h-5 w-5 shrink-0" aria-hidden="true" />
            {{ format.toUpperCase() }}
          </a>
        </div>
      </div>

      <div class="space-y-4 transition-opacity lg:grid lg:grid-cols-[minmax(17rem,22rem)_minmax(0,1fr)] lg:items-start lg:gap-5 lg:space-y-0" :class="{ 'opacity-60': historyLoading }" :aria-busy="historyLoading">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm lg:p-5 dark:border-slate-800 dark:bg-slate-900">
          <h2 class="mb-2 text-lg font-extrabold">Daily</h2>
          <ul class="divide-y divide-slate-200 dark:divide-slate-800">
            <li v-for="day in history.days.slice().reverse()" :key="day.date" class="py-3">
              <div class="mb-2 flex items-center justify-between gap-3">
                <span class="font-bold">{{ dayLabel(day.date) }}</span>
                <span class="font-extrabold text-water">{{ formatVolume(day.effective_volume_ml) }}</span>
              </div>
              <div class="h-2 overflow-hidden rounded bg-slate-200 dark:bg-slate-700">
                <div class="h-full rounded" :class="day.percent >= 100 ? 'bg-mint' : 'bg-water'" :style="{ width: `${Math.min(day.percent, 100)}%` }" />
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
              <div v-for="event in group.items" :key="event.id" class="flex items-start justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
                <div class="min-w-0">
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
