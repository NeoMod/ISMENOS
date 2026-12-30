import { computed, ref } from 'vue';
import { api, type NotificationRule, type NotificationTarget } from './api';
import { errorMessage } from './forms';

export const notificationTargets = ref<NotificationTarget[]>([]);
export const notificationRules = ref<NotificationRule[]>([]);
export const notificationSettingsLoading = ref(false);
export const notificationSettingsError = ref('');
export const enabledNotificationTargets = computed(() => notificationTargets.value.filter((item) => item.enabled));

export async function loadNotificationSettings() {
  notificationSettingsLoading.value = true;
  notificationSettingsError.value = '';

  try {
    const [targetsData, rulesData] = await Promise.all([
      api.notificationTargets(),
      api.notificationRules(),
    ]);
    notificationTargets.value = targetsData.items;
    notificationRules.value = rulesData.items;
  } catch (caught) {
    notificationTargets.value = [];
    notificationRules.value = [];
    notificationSettingsError.value = errorMessage(caught, 'Notification settings unavailable.');
  } finally {
    notificationSettingsLoading.value = false;
  }
}
