<script setup lang="ts">
import { computed } from 'vue';
import { dayLabel } from '../format';
import { formatVolume, loading, profile, weekly } from '../store';

const weeklyAverageMl = computed(() => Math.round(weekly.value.totals.effective_volume_ml / Math.max(weekly.value.days.length, 1)));

const weeklyDays = computed(() => weekly.value.days.map((day) => {
  const target = Math.max(day.target_ml || profile.value.daily_target_ml || 1, 1);
  const effective = Math.max(day.effective_volume_ml || day.volume_ml || 0, 0);
  const percent = Math.max(Math.round((effective / target) * 100), 0);

  return {
    ...day,
    label: dayLabel(day.date),
    effective,
    target,
    percent,
    barPercent: Math.min(percent, 100),
  };
}));
</script>

<template>
  <section class="space-y-4 lg:gap-5 lg:space-y-0 lg:grid lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:items-start">
    <template v-if="loading">
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading stats…</p>
        <div class="mt-4 space-y-3">
          <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
          <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
          <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
        </div>
      </div>
    </template>
    <template v-else>
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
      <div class="mb-2">
        <h2 class="text-lg font-extrabold">Last 7 days</h2>
        <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Each bar shows progress toward your daily target.</p>
      </div>
      <div v-if="weeklyDays.length" class="space-y-3">
        <div
          v-for="day in weeklyDays"
          :key="day.date"
          class="rounded-2xl border border-slate-200/80 bg-slate-50/90 p-3 dark:border-slate-800 dark:bg-slate-950/60"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="font-bold">{{ day.label }}</p>
              <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ formatVolume(day.effective) }} of {{ formatVolume(day.target) }}</p>
            </div>
            <span class="shrink-0 rounded-full bg-slate-900 px-2.5 py-1 text-xs font-bold text-white dark:bg-slate-100 dark:text-slate-900">{{ day.percent }}%</span>
          </div>
          <div class="mt-3 h-3 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
            <div
              class="h-full rounded-full bg-gradient-to-r from-cyan-500 via-sky-500 to-emerald-500 transition-all duration-500"
              :style="{ width: `${day.barPercent}%` }"
            />
          </div>
          <div class="mt-2 flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">
            <span>{{ day.event_count }} events</span>
            <span>{{ day.percent > 100 ? `${day.percent - 100}% over` : `${Math.max(100 - day.percent, 0)}% left` }}</span>
          </div>
        </div>
      </div>
      <div v-else class="rounded-2xl bg-slate-50 px-4 py-6 text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        No stats yet.
      </div>
    </div>
    <div class="grid grid-cols-2 gap-3">
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Average</p>
        <p class="mt-2 text-2xl font-extrabold">{{ formatVolume(weeklyAverageMl) }}</p>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Completion</p>
        <p class="mt-2 text-2xl font-extrabold">{{ weekly.totals.percent }}%</p>
      </div>
    </div>
    </template>
  </section>
</template>
