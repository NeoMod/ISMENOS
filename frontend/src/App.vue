<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watchEffect, type Component } from 'vue';
import { BarChart3, History, Home, LogOut, Moon, Settings, Sun, UserRound } from 'lucide-vue-next';
import { api } from './api';
import { goTo, route, type Tab } from './nav';
import { loadNotificationSettings } from './notifications';
import { loadPushState } from './push';
import { dismissToast, error, isDark, isSaving, loadAll, loading, profile, runMutation, systemDark, toasts } from './store';
import HoldButton from './components/HoldButton.vue';
import PhoneNav from './components/PhoneNav.vue';
import ToastStack from './components/ToastStack.vue';
import HistoryView from './views/HistoryView.vue';
import SettingsView from './views/SettingsView.vue';
import StatsView from './views/StatsView.vue';
import TodayView from './views/TodayView.vue';

const TABS: { id: Tab; label: string; icon: Component; view: Component }[] = [
  { id: 'today', label: 'Today', icon: Home, view: TodayView },
  { id: 'history', label: 'History', icon: History, view: HistoryView },
  { id: 'stats', label: 'Stats', icon: BarChart3, view: StatsView },
  { id: 'settings', label: 'Settings', icon: Settings, view: SettingsView },
];

const tabIndex = computed(() => TABS.findIndex((tab) => tab.id === route.value.tab));
const activeTab = computed(() => TABS[tabIndex.value]);
const systemDarkQuery = window.matchMedia('(prefers-color-scheme: dark)');

function syncSystemDark() {
  systemDark.value = systemDarkQuery.matches;
}

async function toggleTheme() {
  const previous = profile.value.theme;
  const theme = isDark.value ? 'light' : 'dark';
  profile.value.theme = theme;

  // Only the theme is sent and kept: the profile form may hold edits that are not saved yet.
  if (!await runMutation('save-theme', async () => { await api.updateMe({ theme }); })) {
    profile.value.theme = previous;
  }
}

function logOut() {
  window.location.assign('/logout');
}

// Set on <html> because Tailwind's dark: utilities only match descendants of .dark.
watchEffect(() => {
  document.documentElement.classList.toggle('dark', isDark.value);
});

onMounted(() => {
  systemDarkQuery.addEventListener('change', syncSystemDark);
  loadAll();
  loadPushState();
  loadNotificationSettings();
});

onBeforeUnmount(() => {
  systemDarkQuery.removeEventListener('change', syncSystemDark);
});
</script>

<template>
  <div class="text-ink dark:text-slate-50 lg:grid lg:min-h-dvh lg:grid-cols-[15rem_minmax(0,1fr)]">
    <ToastStack :toasts="toasts" @dismiss="dismissToast" />

    <PhoneNav :tabs="TABS" :active="activeTab.id" />

    <div class="hidden border-r border-slate-200 bg-white/95 px-4 py-8 lg:sticky lg:top-0 lg:block lg:h-dvh dark:border-slate-800 dark:bg-slate-950/95">
      <p class="mb-6 px-4 text-xl font-extrabold text-water">ISMENOS</p>
      <nav class="relative grid" aria-label="Main" :style="{ '--tab': tabIndex }">
        <span class="pill tab-pill rounded-xl" aria-hidden="true" />
        <button
          v-for="tab in TABS"
          :key="tab.id"
          type="button"
          class="tap relative flex items-center gap-3 rounded-xl px-4 text-base font-bold"
          :class="tab.id === activeTab.id ? 'text-white' : 'text-slate-500 dark:text-slate-400'"
          :aria-current="tab.id === activeTab.id ? 'page' : undefined"
          @click="goTo(tab.id)"
        >
          <component :is="tab.icon" class="h-5 w-5" aria-hidden="true" />
          {{ tab.label }}
        </button>
      </nav>
    </div>

    <main class="mx-auto w-full max-w-[720px] px-4 pb-36 pt-4 sm:px-5 lg:max-w-[1680px] lg:px-10 lg:py-8">
      <header class="mb-5 flex items-center justify-between gap-3">
        <div>
          <p class="text-sm font-semibold text-water lg:hidden">ISMENOS</p>
          <h1 class="mt-1 text-2xl font-extrabold lg:text-3xl">{{ activeTab.label }}</h1>
          <div v-if="loading" class="mt-2 h-4 w-24 animate-pulse rounded-full bg-slate-200 dark:bg-slate-800" />
          <p v-else class="mt-1 text-sm font-medium text-slate-500 dark:text-slate-400">{{ profile.display_name || 'Account' }}</p>
        </div>
        <div class="flex items-center gap-2">
          <button
            class="tap grid place-items-center rounded-xl border shadow-calm"
            :class="isDark ? 'border-indigo-400 bg-indigo-900 text-indigo-100' : 'border-amber-300 bg-amber-100 text-amber-500'"
            type="button"
            :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
            :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
            :disabled="loading || isSaving"
            @click="toggleTheme"
          >
            <Transition name="theme" mode="out-in">
              <Moon v-if="isDark" class="h-6 w-6 fill-current" aria-hidden="true" />
              <Sun v-else class="h-6 w-6 fill-current" aria-hidden="true" />
            </Transition>
          </button>
          <HoldButton class="profile-btn" label="Your profile" icon tappable aria-describedby="profile-help" @tap="goTo('settings', 'profile')" @confirm="logOut">
            <UserRound class="h-5 w-5" />
            <template #tip>
              <span class="profile-tip-row"><UserRound class="h-4 w-4" /> Tap for profile</span>
              <span class="profile-tip-row profile-tip-hold"><LogOut class="h-4 w-4" /> Hold to log out</span>
            </template>
          </HoldButton>
          <span id="profile-help" class="sr-only">Hold to log out. Log out is also on the profile page.</span>
        </div>
      </header>

      <div v-if="error" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
        {{ error }}
      </div>

      <component :is="activeTab.view" />
    </main>

    <div v-if="loading" class="fixed inset-x-0 top-0 h-1 overflow-hidden bg-slate-200 dark:bg-slate-800">
      <div class="h-full w-1/2 animate-pulse bg-water"></div>
    </div>
  </div>
</template>
