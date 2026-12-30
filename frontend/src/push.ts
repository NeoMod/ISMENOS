import { computed, ref } from 'vue';
import { api, ApiError, type PushConfig, type PushSubscriptionItem } from './api';
import { errorMessage } from './forms';
import { showToast } from './store';

export type PushPermissionState = NotificationPermission | 'unsupported';
export const pushConfig = ref<PushConfig | null>(null);
export const pushSubscriptions = ref<PushSubscriptionItem[]>([]);
export const pushDeviceSubscription = ref<PushSubscription | null>(null);
export const pushLoading = ref(false);
export const pushError = ref('');
export const pushSupported = ref(false);
export const pushPermission = ref<PushPermissionState>('unsupported');
export const pushConfigured = computed(() => Boolean(pushConfig.value?.enabled && pushConfig.value.public_key));
export const pushCurrentEndpoint = computed(() => pushDeviceSubscription.value?.endpoint ?? null);

/** A subscription only works with the server key it was made for, so one from before a key change does not count. */
function matchesServerKey(subscription: PushSubscription): boolean {
  const key = subscription.options?.applicationServerKey;
  if (!key || !pushConfig.value?.public_key) return true;
  const [used, wanted] = [new Uint8Array(key), new Uint8Array(vapidKeyToArrayBuffer(pushConfig.value.public_key))];
  return used.length === wanted.length && used.every((byte, index) => byte === wanted[index]);
}

/** The browser alone cannot tell: the server may have dropped this device, and then nothing is sent to it. */
export const pushDeviceIsSubscribed = computed(() => {
  const subscription = pushDeviceSubscription.value;
  return subscription !== null && matchesServerKey(subscription) && pushSubscriptions.value.some((item) => item.endpoint === subscription.endpoint);
});

/** Resolves to true once the service worker has shown a message with this tag, or to false after the wait. */
export function waitForPush(tag: string, ms: number): Promise<boolean> {
  return new Promise((resolve) => {
    const finish = (shown: boolean) => {
      window.clearTimeout(timer);
      navigator.serviceWorker.removeEventListener('message', onMessage);
      resolve(shown);
    };
    const onMessage = (event: MessageEvent) => {
      if (event.data?.type === 'push-shown' && event.data.tag === tag) finish(true);
    };
    const timer = window.setTimeout(() => finish(false), ms);
    navigator.serviceWorker.addEventListener('message', onMessage);
  });
}
export const pushAccountSubscriptionCount = computed(() => pushSubscriptions.value.length);

export const pushPermissionLabel = computed(() => {
  if (pushPermission.value === 'unsupported') return 'Unsupported';
  return pushPermission.value.charAt(0).toUpperCase() + pushPermission.value.slice(1);
});

export const pushDeviceLabel = computed(() => (pushDeviceIsSubscribed.value ? 'Subscribed' : 'Not subscribed'));

// Push guards carry user-facing guidance; a plain Error would be masked as a generic message by toApiError.
export function pushFailure(message: string): ApiError {
  return new ApiError(0, 'push_unavailable', 'unknown', message);
}

export function updatePushSupportState() {
  pushSupported.value = window.isSecureContext
    && 'Notification' in window
    && 'serviceWorker' in navigator
    && 'PushManager' in window;
  pushPermission.value = 'Notification' in window ? Notification.permission : 'unsupported';
}

export function serviceWorkerPath() {
  return '/service-worker.js';
}

export function serviceWorkerScope() {
  return import.meta.env.PROD ? '/app/' : '/';
}

export function vapidKeyToArrayBuffer(key: string): ArrayBuffer {
  const padding = '='.repeat((4 - (key.length % 4)) % 4);
  const base64 = (key + padding).replace(/-/g, '+').replace(/_/g, '/');
  const raw = window.atob(base64);
  const buffer = new ArrayBuffer(raw.length);
  const output = new Uint8Array(buffer);

  for (let index = 0; index < raw.length; index += 1) {
    output[index] = raw.charCodeAt(index);
  }

  return buffer;
}

export async function registerPushServiceWorker() {
  if (!pushSupported.value) {
    throw pushFailure('Browser does not support push notifications.');
  }

  let registration: ServiceWorkerRegistration;

  try {
    registration = await navigator.serviceWorker.register(serviceWorkerPath(), {
      scope: serviceWorkerScope(),
    });
    await navigator.serviceWorker.ready;
  } catch {
    throw pushFailure('Service worker not available.');
  }

  return registration;
}

export async function currentPushRegistration(options: { ensure?: boolean } = {}): Promise<ServiceWorkerRegistration | null> {
  if (!('serviceWorker' in navigator)) {
    return null;
  }

  const existing = await navigator.serviceWorker.getRegistration(serviceWorkerScope())
    ?? await navigator.serviceWorker.getRegistration();
  if (existing !== undefined && existing !== null) {
    return existing;
  }

  if (!options.ensure) {
    return null;
  }

  try {
    return await registerPushServiceWorker();
  } catch {
    return null;
  }
}

export async function syncCurrentDeviceSubscription(options: { ensureWorker?: boolean } = {}): Promise<PushSubscription | null> {
  updatePushSupportState();

  if (!pushSupported.value) {
    pushDeviceSubscription.value = null;
    return null;
  }

  const registration = await currentPushRegistration({ ensure: options.ensureWorker });
  const browserSubscription = registration ? await registration.pushManager.getSubscription() : null;
  pushDeviceSubscription.value = browserSubscription;

  return browserSubscription;
}

export async function loadPushState() {
  updatePushSupportState();
  pushLoading.value = true;
  pushError.value = '';

  try {
    await syncCurrentDeviceSubscription();

    const [configData, subscriptionsData] = await Promise.all([
      api.pushConfig(),
      api.pushSubscriptions(),
    ]);
    pushConfig.value = configData;
    pushSubscriptions.value = subscriptionsData.items;
  } catch (caught) {
    pushConfig.value = null;
    pushSubscriptions.value = [];
    pushError.value = errorMessage(caught, 'Push status unavailable.');
  } finally {
    pushLoading.value = false;
  }
}

export async function subscribeToPush() {
  pushLoading.value = true;
  pushError.value = '';

  try {
    updatePushSupportState();

    if (!pushSupported.value) {
      throw pushFailure('Push notifications are not supported in this browser or context.');
    }

    if (pushConfig.value === null) {
      await loadPushState();
    }

    if (!pushConfigured.value || !pushConfig.value) {
      throw pushFailure('Push notifications are not configured on server. Missing VAPID config.');
    }

    if (pushPermission.value === 'denied') {
      throw pushFailure('Notification permission denied. Enable notifications in browser settings and try again.');
    }

    if (pushPermission.value !== 'granted') {
      const permission = await Notification.requestPermission();
      pushPermission.value = permission;

      if (permission === 'denied') {
        throw pushFailure('Notification permission denied. Enable notifications in browser settings and try again.');
      }

      if (permission !== 'granted') {
        throw pushFailure('Notification permission was not granted.');
      }
    }

    const registration = await registerPushServiceWorker();
    let browserSubscription = await registration.pushManager.getSubscription();
    if (browserSubscription && !matchesServerKey(browserSubscription)) {
      await browserSubscription.unsubscribe();
      browserSubscription = null;
    }

    if (browserSubscription === null) {
      browserSubscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: vapidKeyToArrayBuffer(pushConfig.value.public_key),
      });
    }

    const payload = browserSubscription.toJSON() as Record<string, unknown>;
    if (!payload.endpoint) {
      throw pushFailure('Browser returned invalid push subscription payload.');
    }

    await api.createPushSubscription(payload);
    pushDeviceSubscription.value = browserSubscription;
    await loadPushState();
    showToast('success', 'Push notifications enabled.');
  } catch (caught) {
    showToast('error', errorMessage(caught, 'Push subscription failed.'));
  } finally {
    pushLoading.value = false;
  }
}

export async function unsubscribeFromPush() {
  pushLoading.value = true;
  pushError.value = '';

  try {
    updatePushSupportState();

    if (!pushSupported.value) {
      throw pushFailure('Push notifications are not supported in this browser or context.');
    }

    const browserSubscription = pushDeviceSubscription.value ?? await syncCurrentDeviceSubscription();
    const endpoint = browserSubscription?.endpoint ?? null;
    const backendSubscription = endpoint
      ? pushSubscriptions.value.find((item) => item.endpoint === endpoint) ?? null
      : null;

    if (browserSubscription === null && backendSubscription === null) {
      throw pushFailure('No current device push subscription found to remove.');
    }

    if (browserSubscription !== null) {
      await browserSubscription.unsubscribe();
    }

    if (backendSubscription !== null) {
      await api.deletePushSubscription(backendSubscription.id);
    }

    pushDeviceSubscription.value = null;
    await loadPushState();
    showToast('success', 'Push notifications disabled on this device.');
  } catch (caught) {
    showToast('error', errorMessage(caught, 'Push unsubscribe failed.'));
  } finally {
    pushLoading.value = false;
  }
}

export async function removeAllPushSubscriptions() {
  pushLoading.value = true;
  pushError.value = '';

  try {
    updatePushSupportState();

    if (pushSupported.value) {
      const browserSubscription = pushDeviceSubscription.value ?? await syncCurrentDeviceSubscription();
      if (browserSubscription !== null) {
        await browserSubscription.unsubscribe();
      }
    }

    await api.deleteAllPushSubscriptions();
    pushDeviceSubscription.value = null;
    await loadPushState();
    showToast('success', 'All push subscriptions removed.');
  } catch (caught) {
    showToast('error', errorMessage(caught, 'Push cleanup failed.'));
  } finally {
    pushLoading.value = false;
  }
}
