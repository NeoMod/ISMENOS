<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Bell, ChevronLeft, ChevronRight, CupSoda, Radio, UserRound, UsersRound } from 'lucide-vue-next';
import { goTo, route } from '../nav';
import { account } from '../store';
import { notificationSettingsError, notificationSettingsLoading } from '../notifications';
import SegmentedControl from '../components/SegmentedControl.vue';
import AppriseTargetsPanel from '../settings/AppriseTargetsPanel.vue';
import ContainersPanel from '../settings/ContainersPanel.vue';
import DrinkTypesPanel from '../settings/DrinkTypesPanel.vue';
import NfcPanel from '../settings/NfcPanel.vue';
import PasswordPanel from '../settings/PasswordPanel.vue';
import PeoplePanel from '../settings/PeoplePanel.vue';
import ProfilePanel from '../settings/ProfilePanel.vue';
import PushDevicesPanel from '../settings/PushDevicesPanel.vue';
import QuickActionsPanel from '../settings/QuickActionsPanel.vue';
import SummaryRulesPanel from '../settings/SummaryRulesPanel.vue';

type Page = { value: string; label: string; panel: Component };
type Group = { id: string; label: string; hint: string; icon: Component; pages: Page[] };

const GROUPS: Group[] = [
  { id: 'profile', label: 'Profile', hint: 'Name, daily target, password', icon: UserRound, pages: [{ value: 'profile', label: 'Profile', panel: ProfilePanel }] },
  {
    id: 'drinks',
    label: 'Drinks',
    hint: 'Quick actions, containers, types',
    icon: CupSoda,
    pages: [
      { value: 'drinks/actions', label: 'Actions', panel: QuickActionsPanel },
      { value: 'drinks/containers', label: 'Containers', panel: ContainersPanel },
      { value: 'drinks/types', label: 'Types', panel: DrinkTypesPanel },
    ],
  },
  { id: 'nfc', label: 'NFC', hint: 'Tags that log a drink', icon: Radio, pages: [{ value: 'nfc', label: 'NFC', panel: NfcPanel }] },
  {
    id: 'notifications',
    label: 'Notifications',
    hint: 'Daily summary, devices, Apprise',
    icon: Bell,
    pages: [
      { value: 'notifications/summary', label: 'Summary', panel: SummaryRulesPanel },
      { value: 'notifications/devices', label: 'Devices', panel: PushDevicesPanel },
      { value: 'notifications/apprise', label: 'Apprise', panel: AppriseTargetsPanel },
    ],
  },
];

const PEOPLE: Group = { id: 'people', label: 'People', hint: 'Who can sign in', icon: UsersRound, pages: [{ value: 'people', label: 'People', panel: PeoplePanel }] };
const groups = computed(() => (account.value.is_admin ? [...GROUPS, PEOPLE] : GROUPS));

// Phones show the menu first; wide screens have room for the menu and a page, so they start on Profile.
const menuOnly = computed(() => !groups.value.some((item) => item.pages.some((page) => page.value === route.value.page)));
const page = computed(() => (menuOnly.value ? 'profile' : route.value.page));
const group = computed(() => groups.value.find((item) => item.pages.some((entry) => entry.value === page.value)) ?? GROUPS[0]);
const panel = computed(() => group.value.pages.find((entry) => entry.value === page.value)?.panel);
</script>

<template>
  <div class="lg:grid lg:grid-cols-[18rem_minmax(0,1fr)] lg:items-start lg:gap-6">
    <nav class="space-y-2 lg:sticky lg:top-8" :class="{ 'hidden lg:block': !menuOnly }" aria-label="Settings">
      <button
        v-for="item in groups"
        :key="item.id"
        class="tap flex w-full items-center gap-3 rounded-2xl border bg-white px-4 py-3 text-left dark:bg-slate-900"
        :class="item.id === group.id ? 'border-slate-200 dark:border-slate-800 lg:border-water lg:dark:border-water' : 'border-slate-200 dark:border-slate-800'"
        type="button"
        :aria-current="!menuOnly && item.id === group.id ? 'page' : undefined"
        @click="goTo('settings', item.pages[0].value)"
      >
        <component :is="item.icon" class="h-6 w-6 shrink-0 text-water" aria-hidden="true" />
        <span class="min-w-0 flex-1">
          <span class="block font-bold">{{ item.label }}</span>
          <span class="block text-sm font-medium text-slate-500 dark:text-slate-400">{{ item.hint }}</span>
        </span>
        <ChevronRight class="h-5 w-5 shrink-0 text-slate-400 lg:hidden" aria-hidden="true" />
      </button>
    </nav>

    <div class="max-w-3xl flex-col gap-4" :class="menuOnly ? 'hidden lg:flex' : 'flex'">
      <button class="tap -ml-2 inline-flex items-center self-start gap-1 rounded-lg px-2 font-bold text-water lg:hidden" type="button" @click="goTo('settings')">
        <ChevronLeft class="h-5 w-5" aria-hidden="true" />
        All settings
      </button>
      <SegmentedControl v-if="group.pages.length > 1" :model-value="page" :options="group.pages" :label="group.label" @update:model-value="goTo('settings', $event)" />
      <div v-if="group.id === 'notifications' && notificationSettingsError" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
        {{ notificationSettingsError }}
      </div>
      <div v-if="group.id === 'notifications' && notificationSettingsLoading" class="rounded-lg bg-slate-50 px-3 py-4 text-center text-sm font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
        Loading notification settings…
      </div>
      <component :is="panel" />
      <PasswordPanel v-if="group.id === 'profile'" />
    </div>
  </div>
</template>
