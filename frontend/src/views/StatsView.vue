<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue';
import { CalendarCheck, Droplets, Flame, Trophy } from 'lucide-vue-next';
import RangePicker from '../components/RangePicker.vue';
import { dayLabel } from '../format';
import { formatVolume, loadStats, loading, stats, statsLoading, statsRangeDays } from '../store';

// ECharts is large; load it only when this page opens.
const IntakeChart = defineAsyncComponent(() => import('../components/IntakeChart.vue'));

const RANGES = [
  { value: 7, hint: 'One week' },
  { value: 30, hint: 'About a month' },
  { value: 90, hint: 'Three months' },
];

const days = computed(() => stats.value.days);
const newestFirst = computed(() => days.value.slice().reverse());
const reached = (day: { effective_volume_ml: number; target_ml: number }) => day.effective_volume_ml >= day.target_ml;

// Today still counts as open: an unfinished day does not break the streak.
const streak = computed(() => {
  const list = newestFirst.value;
  const start = list.length && !reached(list[0]) ? 1 : 0;
  const end = list.findIndex((day, index) => index >= start && !reached(day));
  return (end === -1 ? list.length : end) - start;
});

const best = computed(() => days.value.reduce<(typeof days.value)[number] | null>((top, day) => (day.effective_volume_ml > (top?.effective_volume_ml ?? 0) ? day : top), null));

const tiles = computed(() => [
  { label: 'Daily average', value: formatVolume(Math.round(stats.value.totals.effective_volume_ml / Math.max(days.value.length, 1))), note: `${Math.round(stats.value.totals.percent)}% of target`, icon: Droplets },
  { label: 'Target reached', value: `${days.value.filter(reached).length} of ${days.value.length}`, note: 'days', icon: CalendarCheck },
  { label: 'Current streak', value: streak.value === 1 ? '1 day' : `${streak.value} days`, note: streak.value === days.value.length ? 'the whole range' : 'in a row', icon: Flame },
  { label: 'Best day', value: best.value ? formatVolume(best.value.effective_volume_ml) : '–', note: best.value ? dayLabel(best.value.date) : 'nothing logged yet', icon: Trophy },
]);
</script>

<template>
  <section class="space-y-4 lg:space-y-5">
    <div v-if="loading" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
      <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading stats…</p>
      <div class="mt-4 h-64 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
    </div>
    <template v-else>
      <RangePicker class="w-full justify-between sm:w-auto" :model-value="statsRangeDays" :options="RANGES" :disabled="statsLoading" label="Stats range" @update:model-value="loadStats($event)" />

      <div class="space-y-4 transition-opacity lg:space-y-5" :class="{ 'opacity-60': statsLoading }" :aria-busy="statsLoading">
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-5">
          <div v-for="tile in tiles" :key="tile.label" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm lg:p-5 dark:border-slate-800 dark:bg-slate-900">
            <dt class="flex items-center gap-2 text-sm font-semibold text-slate-500 dark:text-slate-400">
              <component :is="tile.icon" class="h-4 w-4 shrink-0 text-water" aria-hidden="true" />
              {{ tile.label }}
            </dt>
            <dd class="mt-2 text-2xl font-extrabold">{{ tile.value }}</dd>
            <dd class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ tile.note }}</dd>
          </div>
        </dl>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm lg:p-6 dark:border-slate-800 dark:bg-slate-900">
          <h2 class="text-lg font-extrabold">Last {{ statsRangeDays }} days</h2>
          <div class="mb-3 flex flex-wrap items-center justify-between gap-x-6 gap-y-1 text-sm font-medium text-slate-500 dark:text-slate-400">
            <p>Water per day, adjusted for hydration.</p>
            <p v-if="newestFirst.length" class="flex items-center gap-2">
              <span class="w-6 border-t-2 border-dashed border-slate-500 dark:border-slate-400" aria-hidden="true" />
              Target {{ formatVolume(newestFirst[0].target_ml) }}
            </p>
          </div>
          <div class="min-h-64 lg:min-h-80"><IntakeChart :days="days" /></div>
        </div>

        <details class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-calm lg:p-6 dark:border-slate-800 dark:bg-slate-900" :open="statsRangeDays === 7">
          <summary class="cursor-pointer text-lg font-extrabold">Day by day</summary>
          <table class="mt-3 w-full text-left text-sm font-medium">
            <thead class="text-slate-500 dark:text-slate-400">
              <tr>
                <th class="py-2 pr-2 font-semibold" scope="col">Day</th>
                <th class="py-2 pr-2 text-right font-semibold" scope="col">Water</th>
                <th class="hidden py-2 pr-2 text-right font-semibold sm:table-cell" scope="col">Target</th>
                <th class="hidden py-2 pr-2 text-right font-semibold sm:table-cell" scope="col">Drinks</th>
                <th class="py-2 text-right font-semibold" scope="col">Progress</th>
              </tr>
            </thead>
            <tbody class="tabular-nums">
              <tr v-for="day in newestFirst" :key="day.date" class="border-t border-slate-200 dark:border-slate-800">
                <th class="py-2.5 pr-2 font-bold" scope="row">{{ dayLabel(day.date) }}</th>
                <td class="py-2.5 pr-2 text-right">{{ formatVolume(day.effective_volume_ml) }}</td>
                <td class="hidden py-2.5 pr-2 text-right text-slate-500 sm:table-cell dark:text-slate-400">{{ formatVolume(day.target_ml) }}</td>
                <td class="hidden py-2.5 pr-2 text-right text-slate-500 sm:table-cell dark:text-slate-400">{{ day.event_count }}</td>
                <td class="py-2.5 text-right font-bold">{{ Math.round(day.percent) }}%</td>
              </tr>
            </tbody>
          </table>
        </details>
      </div>
    </template>
  </section>
</template>
