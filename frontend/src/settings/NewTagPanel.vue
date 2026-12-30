<script setup lang="ts">
import { ref } from 'vue';
import { Copy, X } from 'lucide-vue-next';
import type { NfcTag } from '../api';
import { showToast } from '../store';
import SweepButton from '../components/SweepButton.vue';

/** The address is never shown again, so it stays for a while and waits while someone is using the panel. */
const SHOW_MS = 60000;
const AFTER_COPY_MS = 2500;
const props = defineProps<{ tag: NfcTag }>();
defineEmits<{ close: [] }>();
const field = ref<HTMLInputElement | null>(null);
const copied = ref(false);

async function copy() {
  try {
    await navigator.clipboard.writeText(props.tag.short_url ?? '');
    copied.value = true;
  } catch {
    // Browsers only allow copying from a script on HTTPS pages.
    field.value?.select();
    showToast('warning', 'Could not copy. The address is selected, so copy it by hand.');
  }
}
</script>

<template>
  <section class="float-panel glass" :aria-label="`Address of ${tag.label}`">
    <div class="flex items-start justify-between gap-3">
      <div role="status">
        <h3 class="font-extrabold">{{ tag.label }} is ready</h3>
        <p class="text-sm font-medium text-slate-700 dark:text-slate-200">Write this address to the tag. It is shown only once.</p>
      </div>
      <button class="-mr-2 -mt-2 grid h-11 w-11 shrink-0 place-items-center rounded-full" type="button" aria-label="Close address" @click="$emit('close')"><X class="h-5 w-5" aria-hidden="true" /></button>
    </div>
    <div class="mt-3 flex gap-2">
      <input ref="field" class="tap min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-3 text-sm font-semibold dark:border-slate-700 dark:bg-slate-950" type="text" readonly aria-label="Tag address" :value="tag.short_url" @focus="field?.select()">
      <SweepButton :label="copied ? 'Copied' : 'Copy'" :icon="Copy" :done="copied" @click="copy" />
    </div>
    <span :key="String(copied)" class="float-timer" :class="{ 'float-timer-waits': !copied }" :style="{ '--time': `${copied ? AFTER_COPY_MS : SHOW_MS}ms` }" @animationend="$emit('close')" />
  </section>
</template>
