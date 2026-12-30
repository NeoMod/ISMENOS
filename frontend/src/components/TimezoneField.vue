<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ChevronRight, Globe } from 'lucide-vue-next';
import AccordionField from './AccordionField.vue';

const props = defineProps<{ modelValue: string; inherited: string; open: boolean; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; toggle: [] }>();

const ZONES = [...new Set(['UTC', ...Intl.supportedValuesOf('timeZone')])];
const regionOf = (zone: string) => (zone.includes('/') ? zone.slice(0, zone.indexOf('/')) : 'Other');
const cityOf = (zone: string) => zone.slice(zone.indexOf('/') + 1).replaceAll('_', ' ').replaceAll('/', ' / ');
const REGIONS = [...new Set(ZONES.map(regionOf))].sort((left, right) => Number(left === 'Other') - Number(right === 'Other') || left.localeCompare(right));

const search = ref('');
const region = ref('');
const query = computed(() => search.value.trim().toLowerCase().replaceAll(' ', '_'));
const matches = computed(() => ZONES.filter((zone) => zone.toLowerCase().includes(query.value)).slice(0, 24));

// Open on the region in use, so the current choice is in view.
watch(() => props.open, (open) => {
  if (open) {
    search.value = '';
    region.value = regionOf(props.modelValue || props.inherited);
  }
});

function choose(zone: string) {
  emit('update:modelValue', zone);
  emit('toggle');
}
</script>

<template>
  <AccordionField label="Timezone" :value="modelValue ? modelValue.replaceAll('_', ' ') : `Profile (${inherited.replaceAll('_', ' ')})`" :icon="Globe" :open="open" :disabled="disabled" @toggle="$emit('toggle')">
    <button class="chip mb-2 w-full px-3" type="button" :aria-pressed="modelValue === ''" @click="choose('')">Same as my profile</button>
    <input v-model="search" class="tap w-full rounded-lg border border-slate-300 bg-white px-3 dark:border-slate-700 dark:bg-slate-900" type="search" placeholder="Search a city" aria-label="Search timezones" @keydown.enter.prevent="matches.length === 1 && choose(matches[0])">
    <div v-if="query" class="mt-2 grid gap-1 sm:grid-cols-2">
      <button v-for="zone in matches" :key="zone" class="chip px-3 text-left" type="button" :aria-pressed="zone === modelValue" @click="choose(zone)">{{ zone.replaceAll('_', ' ') }}</button>
      <p v-if="!matches.length" class="py-3 text-sm font-medium text-slate-500 dark:text-slate-400">No timezone matches.</p>
    </div>
    <div v-else class="mt-2 divide-y divide-slate-200 dark:divide-slate-800">
      <div v-for="item in REGIONS" :key="item">
        <button class="flex min-h-[44px] w-full items-center justify-between px-1 text-left text-sm font-bold" type="button" :aria-expanded="region === item" @click="region = region === item ? '' : item">
          {{ item }}
          <ChevronRight class="h-4 w-4 text-slate-400 transition-transform" :class="{ 'rotate-90': region === item }" aria-hidden="true" />
        </button>
        <div v-if="region === item" class="grid max-h-60 grid-cols-2 gap-1 overflow-y-auto pb-2 sm:grid-cols-3">
          <button v-for="zone in ZONES.filter((entry) => regionOf(entry) === item)" :key="zone" class="chip px-2 text-left" type="button" :aria-pressed="zone === modelValue" @click="choose(zone)">{{ cityOf(zone) }}</button>
        </div>
      </div>
    </div>
  </AccordionField>
</template>
