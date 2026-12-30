<script setup lang="ts">
import { ref, watch, type Component } from 'vue';
import { ChevronDown } from 'lucide-vue-next';

const props = defineProps<{ label: string; value: string; open: boolean; icon?: Component; disabled?: boolean }>();
defineEmits<{ toggle: [] }>();

// Long lists are built on first use, and stay so the closing animation has something to close.
const built = ref(props.open);
watch(() => props.open, (open) => {
  built.value ||= open;
});
</script>

<template>
  <div class="overflow-hidden rounded-xl border bg-white transition-colors dark:bg-slate-950" :class="open ? 'border-water' : 'border-slate-300 dark:border-slate-700'">
    <button class="tap flex w-full items-center gap-3 px-3 text-left" type="button" :aria-expanded="open" :disabled="disabled" @click="$emit('toggle')">
      <component :is="icon" v-if="icon" class="h-5 w-5 shrink-0 text-water" aria-hidden="true" />
      <span class="shrink-0 text-base font-semibold text-slate-700 dark:text-slate-200">{{ label }}</span>
      <span class="min-w-0 flex-1 truncate text-right text-base font-extrabold">{{ value }}</span>
      <ChevronDown class="h-5 w-5 shrink-0 text-slate-400 transition-transform duration-300" :class="{ 'rotate-180': open }" aria-hidden="true" />
    </button>
    <div class="grid transition-[grid-template-rows] duration-300 ease-out" :class="open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'" :inert="!open">
      <div class="min-h-0 overflow-hidden">
        <div v-if="built" class="px-3 pb-3 pt-1"><slot /></div>
      </div>
    </div>
  </div>
</template>
