<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ChevronDown, Plus } from 'lucide-vue-next';
import { api, type QuickAction } from '../api';
import { errorMessage } from '../forms';
import { actionIcon, activeQuickActions, customContainerId, customDrinkTypeId, customOpen, defaultDrinkTypeId, isSaving, quickActions, quickActionsSorted, quickActionSubtitle, refreshStats, runMutation, showToast } from '../store';
import CustomIntakeForm from './CustomIntakeForm.vue';

const TOUCH_HOLD_MS = 320;
const MOVE_PX = 8;

const isCustom = (action: QuickAction) => !action.volume_ml && !action.container_id;
const tiles = computed(() => activeQuickActions.value.filter((action) => !isCustom(action)));
const custom = computed(() => activeQuickActions.value.find(isCustom));

const grid = ref<HTMLElement | null>(null);
const dragged = ref<QuickAction | null>(null);
const ghost = ref({ x: 0, y: 0, width: 0, height: 0 });
const announcement = ref('');
let press: { action: QuickAction; x: number; y: number; dx: number; dy: number; touch: boolean; timer: number } | null = null;
let orderBefore: Map<number, number> | null = null;
let ignoreClick = false;

async function log(action: QuickAction) {
  if (ignoreClick) return;
  await runMutation('log-action', async () => {
    await api.logIntake({ quick_action_id: action.id });
    await refreshStats();
  }, { successMessage: `${action.label} logged.` });
}

function toggleCustom(action: QuickAction) {
  customOpen.value = !customOpen.value;
  customDrinkTypeId.value = action.drink_type_id ?? defaultDrinkTypeId.value;
  customContainerId.value = null;
}

/** Moves a tile among the visible ones; actions that are not shown here keep their place in the full list. */
function moveTo(action: QuickAction, index: number) {
  const visible = tiles.value.filter((item) => item.id !== action.id);
  visible.splice(index, 0, action);
  const shown = new Set(visible.map((item) => item.id));
  const order = quickActionsSorted.value.map((item) => (shown.has(item.id) ? visible.shift()!.id : item.id));

  orderBefore ??= new Map(quickActions.value.map((item) => [item.id, item.sort_order]));
  quickActions.value = quickActions.value.map((item) => ({ ...item, sort_order: (order.indexOf(item.id) + 1) * 10 }));
}

async function saveOrder() {
  const before = orderBefore;
  orderBefore = null;
  if (!before) return;

  try {
    await api.reorderQuickActions(quickActionsSorted.value.map((item) => item.id));
  } catch (caught) {
    quickActions.value = quickActions.value.map((item) => ({ ...item, sort_order: before.get(item.id) ?? item.sort_order }));
    showToast('error', errorMessage(caught));
  }
}

function pressTile(event: PointerEvent, action: QuickAction) {
  if (event.button !== 0 || isSaving.value || tiles.value.length < 2) return;
  const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
  const touch = event.pointerType !== 'mouse';
  ghost.value = { x: box.left, y: box.top, width: box.width, height: box.height };
  press = {
    action, touch, x: event.clientX, y: event.clientY, dx: event.clientX - box.left, dy: event.clientY - box.top,
    timer: touch ? window.setTimeout(lift, TOUCH_HOLD_MS) : 0,
  };
}

function lift() {
  if (!press) return;
  dragged.value = press.action;
  ignoreClick = true;
  if (press.touch) navigator.vibrate?.(15);
}

function drag(event: PointerEvent) {
  if (!press) return;
  if (!dragged.value) {
    if (Math.hypot(event.clientX - press.x, event.clientY - press.y) < MOVE_PX) return;
    // A finger that moves before the hold is over wants to scroll.
    if (press.touch) return drop();
    lift();
  }

  ghost.value = { ...ghost.value, x: event.clientX - press.dx, y: event.clientY - press.dy };
  // offsetLeft/Top ignore the running animation, so tiles do not flicker back and forth.
  const box = grid.value!.getBoundingClientRect();
  const [x, y] = [event.clientX - box.left, event.clientY - box.top];
  const cells = [...grid.value!.querySelectorAll<HTMLElement>('[data-tile]')];
  const over = cells.findIndex((cell) => x >= cell.offsetLeft && x <= cell.offsetLeft + cell.offsetWidth && y >= cell.offsetTop && y <= cell.offsetTop + cell.offsetHeight);
  if (over >= 0 && tiles.value[over]?.id !== press.action.id) moveTo(press.action, over);
}

function drop() {
  window.clearTimeout(press?.timer);
  press = null;
  if (!dragged.value) return;
  dragged.value = null;
  saveOrder();
  // The click that ends a drag must not log a drink.
  window.setTimeout(() => { ignoreClick = false; }, 60);
}

let keyTimer = 0;
function moveByKey(event: KeyboardEvent, action: QuickAction) {
  const step = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }[event.key];
  if (!event.altKey || !step) return;
  event.preventDefault();
  const target = tiles.value.findIndex((item) => item.id === action.id) + step;
  if (target < 0 || target >= tiles.value.length) return;

  const button = event.currentTarget as HTMLElement;
  moveTo(action, target);
  announcement.value = `${action.label} moved to position ${target + 1} of ${tiles.value.length}.`;
  // Reordering can move the focused element in the page, which drops its focus.
  window.requestAnimationFrame(() => button.focus());
  window.clearTimeout(keyTimer);
  keyTimer = window.setTimeout(saveOrder, 600);
}

function holdScroll(event: TouchEvent) {
  if (dragged.value) event.preventDefault();
}

onMounted(() => {
  window.addEventListener('pointermove', drag);
  window.addEventListener('pointerup', drop);
  window.addEventListener('pointercancel', drop);
  window.addEventListener('touchmove', holdScroll, { passive: false });
});
onBeforeUnmount(() => {
  window.removeEventListener('pointermove', drag);
  window.removeEventListener('pointerup', drop);
  window.removeEventListener('pointercancel', drop);
  window.removeEventListener('touchmove', holdScroll);
  drop();
  window.clearTimeout(keyTimer);
  saveOrder();
});
</script>

<template>
  <div class="flex flex-col rounded-[28px] bg-[#0b4fae] bg-gradient-to-br from-[#1268d8] to-[#083b85] p-4 text-white shadow-[0_18px_40px_rgba(11,79,174,0.28)] lg:p-5">
    <h2 class="text-lg font-extrabold">Quick log</h2>
    <p id="quick-log-help" class="mb-4 text-sm font-medium text-sky-100">Tap to log. Hold and drag to rearrange.</p>
    <div ref="grid" class="relative">
      <TransitionGroup name="tile" tag="div" class="grid grid-cols-2 gap-3 lg:grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))]">
        <button
          v-for="action in tiles"
          :key="action.id"
          data-tile
          type="button"
          class="quick-tile"
          :class="{ 'quick-tile-gap': dragged?.id === action.id }"
          :disabled="isSaving"
          aria-describedby="quick-log-help"
          aria-keyshortcuts="Alt+ArrowLeft Alt+ArrowRight"
          @pointerdown="pressTile($event, action)"
          @contextmenu.prevent
          @dragstart.prevent
          @keydown="moveByKey($event, action)"
          @click="log(action)"
        >
          <span class="quick-badge" :style="{ '--tint': action.color }"><component :is="actionIcon(action)" class="h-6 w-6" aria-hidden="true" /></span>
          <span class="min-w-0">
            <span class="block truncate text-base font-extrabold">{{ action.label }}</span>
            <span class="block truncate text-sm font-medium text-slate-600 dark:text-slate-300">{{ quickActionSubtitle(action) }}</span>
          </span>
        </button>
      </TransitionGroup>
    </div>
    <p class="sr-only" aria-live="polite">{{ announcement }}</p>

    <div v-if="custom" class="mt-3 overflow-hidden rounded-2xl border border-white/30 bg-white/10">
      <button class="tap flex w-full items-center gap-3 px-3 py-2 text-left font-bold transition-colors hover:bg-white/10" type="button" :aria-expanded="customOpen" @click="toggleCustom(custom)">
        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-white text-[#0b4fae]"><Plus class="h-5 w-5 transition-transform duration-300" :class="{ 'rotate-45': customOpen }" aria-hidden="true" /></span>
        <span class="flex-1">{{ custom.label }}</span>
        <span class="text-sm font-medium text-sky-100">Any amount</span>
        <ChevronDown class="h-5 w-5 transition-transform duration-300" :class="{ 'rotate-180': customOpen }" aria-hidden="true" />
      </button>
      <Transition name="unfold">
        <div v-if="customOpen" class="grid grid-rows-[1fr]">
          <div class="min-h-0 overflow-hidden"><div class="m-2 rounded-xl bg-white p-3 text-ink dark:bg-slate-900 dark:text-slate-50"><CustomIntakeForm /></div></div>
        </div>
      </Transition>
    </div>

    <Teleport to="body">
      <div v-if="dragged" class="quick-tile quick-ghost" :style="{ left: `${ghost.x}px`, top: `${ghost.y}px`, width: `${ghost.width}px`, height: `${ghost.height}px` }" aria-hidden="true">
        <span class="quick-badge" :style="{ '--tint': dragged.color }"><component :is="actionIcon(dragged)" class="h-6 w-6" /></span>
        <span class="truncate text-base font-extrabold">{{ dragged.label }}</span>
      </div>
    </Teleport>
  </div>
</template>
