<script setup lang="ts">
import { computed } from 'vue';
import { Download } from 'lucide-vue-next';
import { dayLabel, formatTime } from '../format';
import { eventMeta, formatVolume, history, historyLoading, historyRangeDays, loadHistory, loading } from '../store';
import SegmentedControl from '../components/SegmentedControl.vue';

const HISTORY_RANGE_OPTIONS = [{ value: 7, label: '7d' }, { value: 14, label: '14d' }, { value: 30, label: '30d' }];
const historyRangeLabel = computed(() => `${historyRangeDays.value} days`);
</script>

<template>
  <section class="space-y-4 lg:gap-5 lg:space-y-0 lg:grid lg:grid-cols-2 lg:items-start">
    <template v-if="loading">
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading history…</p>
        <div class="mt-4 space-y-3">
          <div class="h-12 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
          <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
          <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
        </div>
      </div>
    </template>
    <template v-else>
    <div class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-calm dark:border-slate-800 dark:bg-slate-900">
      <div>
        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Range</p>
        <p class="text-base font-extrabold">{{ historyRangeLabel }}</p>
      </div>
      <SegmentedControl :model-value="historyRangeDays" :options="HISTORY_RANGE_OPTIONS" :disabled="historyLoading" label="History range" @update:model-value="loadHistory($event)" />
    </div>
    <div class="flex gap-3">
      <a class="tap flex flex-1 items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white" href="/api/export.csv">
        <Download class="h-5 w-5" />
        CSV
      </a>
      <a class="tap flex flex-1 items-center justify-center gap-2 rounded-lg bg-ink px-4 font-bold text-white dark:bg-slate-800" href="/api/export.json">
        <Download class="h-5 w-5" />
        JSON
      </a>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
      <h2 class="mb-3 text-lg font-extrabold">Daily</h2>
      <div class="space-y-2">
        <div v-for="day in history.days.slice().reverse()" :key="day.date" class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800">
          <div class="mb-2 flex items-center justify-between">
            <span class="font-bold">{{ dayLabel(day.date) }}</span>
            <span class="font-extrabold text-water">{{ formatVolume(day.effective_volume_ml) }}</span>
          </div>
          <div class="h-2 overflow-hidden rounded bg-slate-200 dark:bg-slate-700">
            <div class="h-full rounded bg-water" :style="{ width: `${Math.min(day.percent, 100)}%` }"></div>
          </div>
        </div>
        <div v-if="!history.days.length && !historyLoading" class="rounded-xl bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
          No history yet.
        </div>
        <div v-if="historyLoading" class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
          Loading history…
        </div>
      </div>
    </div>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
      <h2 class="mb-3 text-lg font-extrabold">Events</h2>
      <div class="space-y-2">
        <div v-for="event in history.events.filter((item) => item.volume_ml > 0 && !item.undone_at)" :key="event.id" class="flex items-start justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
          <div class="min-w-0">
            <p class="font-bold">{{ event.quick_action_label || event.drink_type_name || 'Water' }}</p>
            <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ eventMeta(event) }}</p>
            <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">{{ new Date(event.event_time.endsWith('Z') ? event.event_time : `${event.event_time}Z`).toLocaleDateString([], { month: 'short', day: 'numeric' }) }} · {{ formatTime(event) }} · {{ event.source }}</p>
          </div>
          <span class="font-extrabold text-water">{{ formatVolume(event.volume_ml) }}</span>
        </div>
        <div v-if="history.events.filter((item) => item.volume_ml > 0 && !item.undone_at).length === 0" class="rounded-xl bg-slate-50 px-3 py-4 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
          No matching events in this range.
        </div>
      </div>
    </div>
    </template>
  </section>
</template>
