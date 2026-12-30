<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Check, Undo2 } from 'lucide-vue-next';
import { api } from '../api';
import { formatVolume, isPending, isSaving, loading, profile, refreshStats, runMutation, today } from '../store';
import HoldButton from '../components/HoldButton.vue';
import LiquidDrop from '../components/LiquidDrop.vue';
import QuickLogCard from '../components/QuickLogCard.vue';
import RecentCard from '../components/RecentCard.vue';

const todayValue = computed(() => today.value.totals.effective_volume_ml);
const todayTarget = computed(() => today.value.totals.target_ml || profile.value.daily_target_ml);
const todayPercent = computed(() => Math.min(999, Math.round((todayValue.value / Math.max(todayTarget.value, 1)) * 100)));
const fillPercent = computed(() => Math.min(Math.max(todayPercent.value, 0), 100));
const remaining = computed(() => formatVolume(Math.max(todayTarget.value - todayValue.value, 0)));
const drinks = computed(() => today.value.events.filter((event) => event.volume_ml > 0 && !event.undone_at));
const undone = ref(false);
let undoneTimer = 0;

async function undoLast() {
  const last = drinks.value[0];
  if (!last) return;

  const success = await runMutation('undo-last', async () => {
    await api.undo(last.id);
    await refreshStats();
  }, {
    successMessage: 'Last event undone.',
  });

  if (success) {
    undone.value = true;
    window.clearTimeout(undoneTimer);
    undoneTimer = window.setTimeout(() => { undone.value = false; }, 1800);
  }
}

onBeforeUnmount(() => window.clearTimeout(undoneTimer));
</script>

<template>
  <section class="space-y-4 lg:gap-5 lg:space-y-0 today-grid">
    <template v-if="loading">
      <div class="rounded-[28px] border border-slate-200 bg-white p-5 shadow-calm dark:border-slate-800 dark:bg-slate-900" role="status">
        <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Loading dashboard…</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-[minmax(0,240px),1fr]">
          <div class="h-[212px] animate-pulse rounded-[26px] bg-slate-100 dark:bg-slate-800" />
          <div class="space-y-3">
            <div class="grid grid-cols-2 gap-3">
              <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
              <div class="h-20 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
            </div>
            <div class="h-12 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
          </div>
        </div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-3 h-5 w-24 animate-pulse rounded-full bg-slate-100 dark:bg-slate-800" />
        <div class="grid grid-cols-2 gap-3">
          <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
          <div class="h-28 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800" />
        </div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-3 h-5 w-20 animate-pulse rounded-full bg-slate-100 dark:bg-slate-800" />
        <div class="space-y-2">
          <div class="h-16 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800" />
          <div class="h-16 animate-pulse rounded-xl bg-slate-100 dark:bg-slate-800" />
        </div>
      </div>
    </template>
    <template v-else>
      <div class="flex flex-col justify-center rounded-[28px] border border-sky-100 bg-gradient-to-br from-white via-sky-50 to-cyan-100 p-5 shadow-[0_18px_40px_rgba(14,116,144,0.14)] lg:p-8 dark:border-slate-800 dark:bg-slate-900 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950 dark:shadow-calm">
        <div class="grid items-center gap-5 lg:gap-8 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
          <LiquidDrop :percent="fillPercent">
            <p class="text-3xl font-black tracking-tight lg:text-4xl">{{ formatVolume(todayValue) }}</p>
            <p class="mt-1 text-sm font-bold">{{ todayPercent }}% of {{ formatVolume(todayTarget) }}</p>
          </LiquidDrop>

          <div class="space-y-4">
            <div class="flex items-center gap-4 lg:hidden">
              <svg class="h-20 w-20 shrink-0 -rotate-90" viewBox="0 0 80 80" aria-hidden="true">
                <circle cx="40" cy="40" r="33" fill="none" stroke-width="9" class="stroke-sky-200 dark:stroke-slate-700" />
                <circle cx="40" cy="40" r="33" fill="none" stroke-width="9" stroke-linecap="round" pathLength="100" class="ring-fill" :class="fillPercent >= 100 ? 'stroke-mint' : 'stroke-water'" :stroke-dasharray="`${fillPercent} 100`" />
              </svg>
              <div>
                <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">Remaining</p>
                <p class="text-2xl font-extrabold">{{ remaining }}</p>
                <p class="text-sm font-medium text-slate-600 dark:text-slate-300">{{ drinks.length === 1 ? '1 drink' : `${drinks.length} drinks` }} today</p>
              </div>
            </div>
            <div class="hidden lg:block">
              <div class="flex items-end justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">Remaining</p>
                  <p class="text-3xl font-extrabold">{{ remaining }}</p>
                </div>
                <p class="text-sm font-medium text-slate-600 dark:text-slate-300">{{ drinks.length === 1 ? '1 drink' : `${drinks.length} drinks` }} today</p>
              </div>
              <div class="mt-3 h-4 overflow-hidden rounded-full bg-sky-200/70 dark:bg-slate-700" role="progressbar" aria-label="Daily target" :aria-valuenow="fillPercent" aria-valuemin="0" aria-valuemax="100">
                <div class="bar-fill h-full rounded-full" :class="fillPercent >= 100 ? 'bg-mint' : 'bg-water'" :style="{ width: `${fillPercent}%` }" />
              </div>
            </div>
            <HoldButton
              label="Undo last event"
              tone="water"
              class="tap w-full rounded-2xl border border-sky-200 bg-white/85 px-4 py-3 text-sm font-bold text-sky-800 shadow-sm transition-colors hover:border-sky-300 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
              :disabled="!drinks.length || isSaving || undone"
              @confirm="undoLast"
            >
              <Check v-if="undone" class="draw-check h-5 w-5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
              <Undo2 v-else class="h-5 w-5" aria-hidden="true" />
              {{ undone ? 'Undone' : isPending('undo-last') ? 'Undoing…' : 'Hold to undo last drink' }}
            </HoldButton>
          </div>
        </div>
      </div>

      <QuickLogCard />
      <RecentCard />
    </template>
  </section>
</template>
