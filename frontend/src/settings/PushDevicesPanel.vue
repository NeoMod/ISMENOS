<script setup lang="ts">
import { Bell, Monitor, Smartphone, Undo2 } from 'lucide-vue-next';
import type { PushSubscriptionItem } from '../api';
import { formatSentAt } from '../format';
import { pushAccountSubscriptionCount, pushConfig, pushConfigured, pushDeviceIsSubscribed, pushDeviceLabel, pushError, pushLoading, pushPermissionLabel, removeAllPushSubscriptions, subscribeToPush, unsubscribeFromPush, pushCurrentEndpoint, pushSubscriptions } from '../push';
import SettingsCard from './SettingsCard.vue';
import HoldButton from '../components/HoldButton.vue';
import SweepButton from '../components/SweepButton.vue';

// Order matters: most browsers also mention Chrome or Safari, and Android also mentions Linux.
const BROWSERS: [RegExp, string][] = [[/Edg/, 'Edge'], [/OPR|Opera/, 'Opera'], [/SamsungBrowser/, 'Samsung Internet'], [/Firefox|FxiOS/, 'Firefox'], [/Chrome|CriOS/, 'Chrome'], [/Safari/, 'Safari']];
const SYSTEMS: [RegExp, string][] = [[/Android/, 'Android'], [/iPhone|iPad/, 'iOS'], [/Windows/, 'Windows'], [/Mac OS/, 'macOS'], [/CrOS/, 'ChromeOS'], [/Linux/, 'Linux']];

function describe(device: PushSubscriptionItem) {
  const agent = device.user_agent ?? '';
  const find = (list: [RegExp, string][]) => list.find(([pattern]) => pattern.test(agent))?.[1];
  const mobile = /Mobi|Android|iPhone|iPad/.test(agent);
  return {
    icon: mobile ? Smartphone : Monitor,
    name: [find(BROWSERS) ?? 'Browser', find(SYSTEMS)].filter(Boolean).join(' on '),
    kind: mobile ? 'Phone or tablet' : 'Computer',
    current: device.endpoint === pushCurrentEndpoint.value,
  };
}
</script>

<template>
  <SettingsCard title="Push devices" description="Browsers that receive push notifications.">
    <div class="space-y-3">
      <div v-if="pushError" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
        {{ pushError }}
      </div>
      <div class="space-y-2 text-sm">
        <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
          <p class="font-semibold text-slate-500 dark:text-slate-400">Permission</p>
          <p class="font-bold">{{ pushPermissionLabel }}</p>
        </div>
        <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
          <p class="font-semibold text-slate-500 dark:text-slate-400">This device</p>
          <p class="font-bold">{{ pushDeviceLabel }}</p>
        </div>
      </div>
      <div v-if="pushSubscriptions.length">
        <h3 class="mb-2 font-extrabold">Your devices</h3>
        <ul class="grid grid-cols-1 gap-2 lg:grid-cols-2" aria-label="Your devices">
          <li v-for="device in pushSubscriptions" :key="device.id" class="flex items-center gap-3 rounded-2xl border px-3 py-3" :class="describe(device).current ? 'border-water bg-sky-50 dark:bg-sky-950' : 'border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800'">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl" :class="describe(device).current ? 'bg-water text-white' : 'bg-white text-water dark:bg-slate-900'"><component :is="describe(device).icon" class="h-6 w-6" aria-hidden="true" /></span>
            <span class="min-w-0 flex-1">
              <span class="block truncate font-bold">{{ describe(device).name }}</span>
              <span class="block truncate text-sm font-medium text-slate-600 dark:text-slate-300">{{ describe(device).kind }}<template v-if="device.created_at">, added {{ formatSentAt(device.created_at) }}</template></span>
            </span>
            <span v-if="describe(device).current" class="shrink-0 rounded-full bg-sky-800 px-2.5 py-1 text-xs font-bold text-white">This device</span>
          </li>
        </ul>
      </div>
      <p v-if="pushConfig && !pushConfigured" class="text-sm font-medium text-slate-500 dark:text-slate-400">
        Server push config missing or disabled. Subscribe will fail until VAPID config is set.
      </p>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <SweepButton v-if="!pushDeviceIsSubscribed" class="w-full" :icon="Bell" :label="pushLoading ? 'Working…' : 'Subscribe this device'" :disabled="pushLoading" @click="subscribeToPush" />
        <SweepButton v-else class="w-full" tone="quiet" :icon="Undo2" label="Unsubscribe this device" :disabled="pushLoading" @click="unsubscribeFromPush" />
      <HoldButton
        v-if="pushAccountSubscriptionCount > 0"
        label="Remove all devices"
        class="tap flex w-full items-center justify-center gap-2 rounded-2xl border border-rose-300 px-4 font-bold text-rose-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-rose-800 dark:text-rose-300"
        :disabled="pushLoading"
        @confirm="removeAllPushSubscriptions"
      >
        <Undo2 class="h-5 w-5" />
        Remove all devices
      </HoldButton>
      </div>
      <p class="text-sm font-medium text-slate-500 dark:text-slate-400">
        Permission is requested only after you click Subscribe this device.
      </p>
    </div>
  </SettingsCard>
</template>
