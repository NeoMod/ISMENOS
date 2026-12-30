import type { Component } from 'vue';
import { Beer, Citrus, Coffee, CupSoda, Droplet, GlassWater, Leaf, Milk, Plus, Wine, Zap } from 'lucide-vue-next';
import type { QuickAction } from './api';

const DRINK_ICONS: [RegExp, Component][] = [
  [/coffee|espresso|cappuccino|caff/i, Coffee],
  [/\btea\b|\bt[eèé]\b|herbal|infusion|matcha/i, Leaf],
  [/sport|electrolyte|energy|isotonic/i, Zap],
  [/juice|lemon|orange|smoothie|succo/i, Citrus],
  [/milk|latte/i, Milk],
  [/soda|cola|soft drink/i, CupSoda],
  [/beer|birra/i, Beer],
  [/wine|vino/i, Wine],
];

const CONTAINER_ICONS: [RegExp, Component][] = [
  [/bottle|flask|thermos|borraccia|bottiglia/i, Milk],
  [/mug|cup|tazza/i, Coffee],
  [/can\b|tumbler|shaker/i, CupSoda],
  [/wine|goblet/i, Wine],
  [/glass|bicchiere/i, GlassWater],
];

export function drinkIcon(name: string): Component {
  return DRINK_ICONS.find(([pattern]) => pattern.test(name))?.[1] ?? Droplet;
}

/** Falls back to the capacity when the name says nothing about the shape. */
export function containerIcon(name: string, capacityMl: number | null): Component {
  return CONTAINER_ICONS.find(([pattern]) => pattern.test(name))?.[1]
    ?? (capacityMl !== null && capacityMl >= 500 ? Milk : GlassWater);
}

export function quickIcon(action: QuickAction) {
  if (action.label.toLowerCase().includes('glass')) return CupSoda;
  if (action.label.toLowerCase().includes('bottle')) return Milk;
  if (action.label.toLowerCase().includes('custom')) return Plus;
  return Droplet;
}
