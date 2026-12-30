<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Bell, CalendarClock, ChevronLeft, ChevronRight, CupSoda, Droplets, Milk, Radio, Send, Smartphone, UserRound, UsersRound, Zap } from 'lucide-vue-next';
import { goTo, route } from '../nav';
import { account } from '../store';
import { notificationSettingsError, notificationSettingsLoading } from '../notifications';
import CarouselSelect from '../components/CarouselSelect.vue';
import AppriseTargetsPanel from '../settings/AppriseTargetsPanel.vue';
import ContainersPanel from '../settings/ContainersPanel.vue';
import DrinkTypesPanel from '../settings/DrinkTypesPanel.vue';
import NfcPanel from '../settings/NfcPanel.vue';
import PasswordPanel from '../settings/PasswordPanel.vue';
import PeoplePanel from '../settings/PeoplePanel.vue';
import ProfilePanel from '../settings/ProfilePanel.vue';
import PushDevicesPanel from '../settings/PushDevicesPanel.vue';
import QuietHoursPanel from '../settings/QuietHoursPanel.vue';
import QuickActionsPanel from '../settings/QuickActionsPanel.vue';
import SchedulePanel from '../settings/SchedulePanel.vue';

type Page = { value: string; label: string; panel: Component; hint: string; icon: Component };
type Group = { id: string; label: string; hint: string; icon: Component; pages: Page[] };

const GROUPS: Group[] = [
  { id: 'profile', label: 'Profile', hint: 'Name, daily target, password', icon: UserRound, pages: [{ value: 'profile', label: 'Profile', hint: 'Name, daily target, password.', icon: UserRound, panel: ProfilePanel }] },
  {
    id: 'drinks',
    label: 'Drinks',
    hint: 'Quick actions, containers, types',
    icon: CupSoda,
    pages: [
      { value: 'drinks/actions', label: 'Actions', hint: 'One-tap shortcuts on Today and for NFC tags.', icon: Zap, panel: QuickActionsPanel },
      { value: 'drinks/containers', label: 'Containers', hint: 'Your glasses and bottles, with their size.', icon: Milk, panel: ContainersPanel },
      { value: 'drinks/types', label: 'Types', hint: 'What you drink and how well it hydrates.', icon: Droplets, panel: DrinkTypesPanel },
    ],
  },
  { id: 'nfc', label: 'NFC', hint: 'Tags that log a drink', icon: Radio, pages: [{ value: 'nfc', label: 'NFC', hint: 'Tags that log a drink.', icon: Radio, panel: NfcPanel }] },
  {
    id: 'notifications',
    label: 'Notifications',
    hint: 'Reminders, daily summary, devices',
    icon: Bell,
    pages: [
      { value: 'notifications/schedule', label: 'Schedule', hint: 'When reminders and summaries arrive.', icon: CalendarClock, panel: SchedulePanel },
      { value: 'notifications/devices', label: 'Devices', hint: 'Phones and browsers that receive them.', icon: Smartphone, panel: PushDevicesPanel },
      { value: 'notifications/apprise', label: 'Apprise', hint: 'Send them to other apps, such as email or chat.', icon: Send, panel: AppriseTargetsPanel },
    ],
  },
];

const PEOPLE: Group = { id: 'people', label: 'People', hint: 'Who can sign in', icon: UsersRound, pages: [{ value: 'people', label: 'People', hint: 'Who can sign in.', icon: UsersRound, panel: PeoplePanel }] };
const groups = computed(() => (account.value.is_admin ? [...GROUPS, PEOPLE] : GROUPS));

// Phones show the menu first; wide screens have room for the menu and a page, so they start on Profile.
const menuOnly = computed(() => !groups.value.some((item) => item.pages.some((page) => page.value === route.value.page)));
const page = computed(() => (menuOnly.value ? 'profile' : route.value.page));
const group = computed(() => groups.value.find((item) => item.pages.some((entry) => entry.value === page.value)) ?? GROUPS[0]);
const panel = computed(() => group.value.pages.find((entry) => entry.value === page.value)?.panel);
</script>

<template>
  <div class="lg:flex lg:items-start lg:gap-6">
    <!-- On desktop the menu keeps only its icons' width; opening it covers the page instead of moving it. -->
    <div class="lg:sticky lg:top-8 lg:z-20 lg:h-[22rem] lg:w-[4.5rem] lg:shrink-0" :class="{ 'hidden lg:block': !menuOnly }">
      <nav class="settings-rail space-y-2 lg:absolute lg:left-0 lg:top-0 lg:space-y-1 lg:rounded-2xl lg:border lg:border-slate-200 lg:bg-white lg:p-2 lg:shadow-calm lg:dark:border-slate-800 lg:dark:bg-slate-900" aria-label="Settings">
        <button
          v-for="item in groups"
          :key="item.id"
          class="tap flex w-full items-center gap-4 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left lg:rounded-xl lg:border-0 lg:px-4 dark:border-slate-800 dark:bg-slate-900"
          :class="item.id === group.id ? 'lg:bg-water lg:text-white lg:dark:bg-water' : 'lg:hover:bg-slate-100 lg:dark:hover:bg-slate-800'"
          type="button"
          :aria-current="!menuOnly && item.id === group.id ? 'page' : undefined"
          @click="goTo('settings', item.pages[0].value)"
        >
          <component :is="item.icon" class="h-6 w-6 shrink-0" :class="item.id === group.id ? 'text-water lg:!text-white' : 'text-water'" aria-hidden="true" />
          <span class="rail-text min-w-0 flex-1 lg:w-52 lg:flex-none">
            <span class="block font-bold">{{ item.label }}</span>
            <span class="block text-sm font-medium lg:whitespace-nowrap" :class="item.id === group.id ? 'text-slate-500 lg:text-white dark:text-slate-400 lg:dark:text-white' : 'text-slate-500 dark:text-slate-400'">{{ item.hint }}</span>
          </span>
          <ChevronRight class="h-5 w-5 text-slate-400 lg:hidden" aria-hidden="true" />
        </button>
      </nav>
    </div>

    <div class="min-w-0 flex-1 flex-col gap-4 lg:gap-5" :class="menuOnly ? 'hidden lg:flex' : 'flex'">
      <button class="tap -ml-2 inline-flex items-center self-start gap-1 rounded-lg px-2 font-bold text-water lg:hidden" type="button" @click="goTo('settings')">
        <ChevronLeft class="h-5 w-5" aria-hidden="true" />
        All settings
      </button>
      <CarouselSelect v-if="group.pages.length > 1" class="w-full lg:max-w-2xl" :model-value="page" :options="group.pages" :label="group.label" @update:model-value="goTo('settings', $event)" />
      <div v-if="group.id === 'notifications' && notificationSettingsError" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
        {{ notificationSettingsError }}
      </div>
      <div v-if="group.id === 'notifications' && notificationSettingsLoading" class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        Loading notification settings…
      </div>
      <div v-if="group.id === 'profile'" class="flex flex-col gap-4 xl:grid xl:grid-cols-2 xl:items-start xl:gap-5">
        <component :is="panel" />
        <PasswordPanel />
      </div>
      <component :is="panel" v-else />
      <QuietHoursPanel v-if="page === 'notifications/schedule'" />
    </div>
  </div>
</template>
