import { nextTick, type Ref } from 'vue';

export function focusField(target: Ref<HTMLElement | null>) {
  nextTick(() => {
    window.requestAnimationFrame(() => {
      target.value?.scrollIntoView({ block: 'center', behavior: 'smooth' });
      target.value?.focus({ preventScroll: true });
    });
  });
}
