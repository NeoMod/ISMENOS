<script setup lang="ts">
import { onMounted, ref } from 'vue';

/** Native modal dialog: it keeps focus inside, closes on Escape and gives focus back. Mount it to open it. */
defineProps<{ title: string; description?: string }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);

onMounted(() => dialog.value?.showModal());
</script>

<template>
  <Teleport to="body">
    <dialog ref="dialog" class="sheet glass" :aria-label="title" @cancel.prevent="emit('close')" @click.self="emit('close')">
      <div class="p-5">
        <h2 class="text-lg font-extrabold">{{ title }}</h2>
        <p v-if="description" class="mt-1 text-sm font-medium text-slate-600 dark:text-slate-300">{{ description }}</p>
        <div class="mt-4"><slot /></div>
      </div>
    </dialog>
  </Teleport>
</template>
