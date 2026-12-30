<script setup lang="ts">
import { computed } from 'vue';
import { ChevronRight, Droplet, Undo2 } from 'lucide-vue-next';
import { api, type QuickAction } from '../api';
import { formatTime } from '../format';
import { quickIcon } from '../icons';
import { goTo } from '../nav';
import { activeQuickActions, customContainerId, customDrinkTypeId, customOpen, defaultDrinkTypeId, eventMeta, formatVolume, isPending, isSaving, loading, profile, quickActionSubtitle, refreshStats, runMutation, today } from '../store';

const todayValue = computed(() => today.value.totals.effective_volume_ml);
const todayTarget = computed(() => today.value.totals.target_ml || profile.value.daily_target_ml);
const todayPercent = computed(() => Math.min(999, Math.round((todayValue.value / Math.max(todayTarget.value, 1)) * 100)));
const todayVisualPercent = computed(() => Math.min(Math.max(todayPercent.value, 0), 100));
const activeEvents = computed(() => today.value.events.filter((event) => event.volume_ml > 0 && !event.undone_at).slice(0, 5));
const lastUndoable = computed(() => today.value.events.find((event) => event.volume_ml > 0 && !event.undone_at));

async function logAction(action: QuickAction) {
  if (!action.volume_ml && !action.container_id) {
    customOpen.value = true;
    customDrinkTypeId.value = action.drink_type_id ?? defaultDrinkTypeId.value;
    customContainerId.value = action.container_id ?? null;
    return;
  }

  await runMutation('log-action', async () => {
    await api.logIntake({ quick_action_id: action.id });
    await refreshStats();
  }, {
    successMessage: `${action.label} logged.`,
  });
}

async function undoLast() {
  if (!lastUndoable.value) return;

  await runMutation('undo-last', async () => {
    await api.undo(lastUndoable.value!.id);
    await refreshStats();
  }, {
    successMessage: 'Last event undone.',
  });
}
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
    <div class="overflow-hidden rounded-[28px] border border-sky-100 bg-gradient-to-br from-white via-sky-50 to-cyan-100 p-5 shadow-[0_18px_40px_rgba(14,116,144,0.14)] dark:border-slate-800 dark:bg-slate-900 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950 dark:shadow-calm">
      <div class="grid items-center gap-4 sm:grid-cols-[minmax(0,240px),1fr]">
        <div class="water-card relative mx-auto w-full max-w-[240px] rounded-[26px] border border-white/70 bg-white/80 p-4 shadow-[inset_0_1px_0_rgba(255,255,255,0.9),0_16px_30px_rgba(14,116,144,0.16)] backdrop-blur dark:border-slate-800/90 dark:bg-slate-900/90 dark:shadow-[inset_0_1px_0_rgba(255,255,255,0.04),0_16px_30px_rgba(15,23,42,0.45)]">
          <div class="relative overflow-hidden rounded-[22px] bg-gradient-to-b from-sky-50 via-cyan-50 to-blue-100 px-4 pb-5 pt-4 dark:from-slate-950 dark:via-slate-900 dark:to-slate-800">
            <div class="water-fill absolute inset-x-0 bottom-0 rounded-b-[22px] bg-gradient-to-t from-cyan-500 via-sky-400 to-cyan-200 opacity-90" :style="{ height: `${todayVisualPercent}%` }" />
            <div class="absolute inset-x-3 bottom-2 h-2 rounded-full bg-white/30 blur-sm dark:bg-sky-100/10" />
            <div class="relative z-10 flex min-h-[176px] flex-col justify-between">
              <div class="flex items-center justify-between">
                <span class="inline-flex items-center gap-2 rounded-full bg-white/80 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.18em] text-sky-700 shadow-sm dark:bg-slate-900/70 dark:text-sky-200">Today</span>
                <Droplet class="h-5 w-5 text-sky-500 dark:text-sky-300" />
              </div>
              <div>
                <p class="text-4xl font-black tracking-tight text-slate-900 dark:text-white">{{ formatVolume(todayValue) }}</p>
                <p class="mt-2 text-sm font-semibold text-slate-700 dark:text-slate-200">{{ todayPercent }}% of {{ formatVolume(todayTarget) }}</p>
              </div>
            </div>
          </div>
        </div>
        <div class="space-y-3">
          <div class="grid grid-cols-2 gap-3">
            <div class="rounded-2xl border border-white/70 bg-white/75 px-3 py-3 shadow-sm backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
              <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">Events</p>
              <p class="mt-1 text-xl font-extrabold">{{ today.events.filter((event) => event.volume_ml > 0 && !event.undone_at).length }}</p>
            </div>
            <div class="rounded-2xl border border-white/70 bg-white/75 px-3 py-3 shadow-sm backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
              <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-slate-500 dark:text-slate-400">Remaining</p>
              <p class="mt-1 text-xl font-extrabold">{{ formatVolume(Math.max(todayTarget - todayValue, 0)) }}</p>
            </div>
          </div>
          <button
            class="tap inline-flex w-full items-center justify-center gap-2 rounded-2xl border border-sky-200 bg-white/85 px-4 py-3 text-sm font-bold text-sky-800 shadow-sm transition hover:border-sky-300 hover:bg-white disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
            type="button"
            :disabled="!lastUndoable || isSaving"
            @click="undoLast"
          >
            <Undo2 class="h-4 w-4" />
            {{ isPending('undo-last') ? 'Undoing…' : 'Undo last event' }}
          </button>
        </div>
      </div>
    </div>

    <div class="flex flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-calm lg:p-5 dark:border-slate-800 dark:bg-slate-900">
      <div class="mb-3 flex items-center justify-between">
        <div>
          <h2 class="text-lg font-extrabold">Quick log</h2>
          <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Fast taps for common drinks.</p>
        </div>
      </div>
      <div class="grid flex-1 grid-cols-2 gap-3 lg:grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))]">
      <button
        v-for="action in activeQuickActions"
        :key="action.id"
        type="button"
        class="tap rounded-2xl border border-slate-200 bg-slate-50 p-4 text-left shadow-sm transition active:scale-[0.99] dark:border-slate-700 dark:bg-slate-800"
        :disabled="isSaving"
        @click="logAction(action)"
      >
        <component :is="quickIcon(action)" class="tint mb-4 h-7 w-7" :style="{ '--tint': action.color }" />
        <span class="block text-lg font-extrabold">{{ action.label }}</span>
        <span class="mt-1 block text-sm font-medium text-slate-500 dark:text-slate-400">{{ quickActionSubtitle(action) }}</span>
      </button>
    </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-calm dark:border-slate-800 dark:bg-slate-900">
      <div class="mb-3 flex items-center justify-between">
        <div>
          <h2 class="text-lg font-extrabold">Recent</h2>
          <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Latest intake on this account.</p>
        </div>
        <button class="tap grid place-items-center rounded-lg text-water" type="button" title="History" @click="goTo('history')">
          <ChevronRight class="h-5 w-5" />
        </button>
      </div>
      <div class="space-y-2">
        <div v-for="event in activeEvents" :key="event.id" class="flex items-start justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3 dark:bg-slate-800">
          <div class="min-w-0">
            <p class="font-bold">{{ event.quick_action_label || event.drink_type_name || 'Water' }}</p>
            <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ eventMeta(event) }}</p>
            <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">{{ formatTime(event) }} · {{ event.source }}</p>
          </div>
          <span class="font-extrabold text-water">{{ formatVolume(event.volume_ml) }}</span>
        </div>
        <div v-if="!activeEvents.length" class="rounded-lg bg-slate-50 px-3 py-8 text-center font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
          No events yet
        </div>
      </div>
    </div>
    </template>
  </section>
</template>
