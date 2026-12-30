<script setup lang="ts">
import { Bell, Undo2 } from 'lucide-vue-next';
import { pushAccountLabel, pushAccountNotice, pushAccountSubscriptionCount, pushConfig, pushConfigured, pushDeviceIsSubscribed, pushDeviceLabel, pushError, pushLoading, pushNotice, pushPermissionLabel, removeAllPushSubscriptions, subscribeToPush, unsubscribeFromPush } from '../push';
import SettingsCard from './SettingsCard.vue';
import HoldButton from '../components/HoldButton.vue';
</script>

<template>
  <SettingsCard title="Push devices" description="Browsers that receive push notifications.">
    <div class="space-y-3">
      <div v-if="pushError" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100" role="alert">
        {{ pushError }}
      </div>
      <div v-if="pushNotice" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100" role="status">
        {{ pushNotice }}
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
        <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-3 dark:bg-slate-800">
          <p class="font-semibold text-slate-500 dark:text-slate-400">Account subscriptions</p>
          <p class="font-bold">{{ pushAccountLabel }}</p>
        </div>
      </div>
      <p v-if="pushAccountNotice" class="text-sm font-medium text-slate-500 dark:text-slate-400">
        {{ pushAccountNotice }}
      </p>
      <p v-if="pushConfig && !pushConfigured" class="text-sm font-medium text-slate-500 dark:text-slate-400">
        Server push config missing or disabled. Subscribe will fail until VAPID config is set.
      </p>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <button v-if="!pushDeviceIsSubscribed" class="tap flex w-full items-center justify-center gap-2 rounded-lg bg-water px-4 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" type="button" :disabled="pushLoading" @click="subscribeToPush">
          <Bell class="h-5 w-5" />
          {{ pushLoading ? 'Working…' : 'Subscribe this device' }}
        </button>
        <button v-if="pushDeviceIsSubscribed" class="tap flex w-full items-center justify-center gap-2 rounded-lg border border-slate-300 px-4 font-bold dark:border-slate-700" type="button" :disabled="pushLoading" @click="unsubscribeFromPush">
          <Undo2 class="h-5 w-5" />
          Unsubscribe this device
        </button>
      </div>
      <HoldButton
        v-if="pushAccountSubscriptionCount > 0"
        label="Remove all devices"
        class="tap flex w-full items-center justify-center gap-2 rounded-lg border border-rose-300 px-4 font-bold text-rose-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-rose-800 dark:text-rose-300"
        :disabled="pushLoading"
        @confirm="removeAllPushSubscriptions"
      >
        <Undo2 class="h-5 w-5" />
        Remove all devices
      </HoldButton>
      <p class="text-sm font-medium text-slate-500 dark:text-slate-400">
        Permission is requested only after you click Subscribe this device.
      </p>
    </div>
  </SettingsCard>
</template>
