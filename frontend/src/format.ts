import { type IntakeEvent } from './api';
import { parseOptionalDecimal } from './forms';

export function formatTime(event: IntakeEvent) {
  const date = new Date(event.event_time.endsWith('Z') ? event.event_time : `${event.event_time}Z`);
  return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

export function formatSentAt(value: string | null | undefined) {
  if (!value) {
    return 'Never';
  }

  const date = new Date(value.endsWith('Z') ? value : `${value}Z`);
  return date.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
}

export function isoDate(value: Date): string {
  const year = value.getFullYear();
  const month = String(value.getMonth() + 1).padStart(2, '0');
  const day = String(value.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

export function dayLabel(dateString: string) {
  const todayDate = isoDate(new Date());
  if (dateString === todayDate) {
    return 'Today';
  }

  return new Date(`${dateString}T00:00:00`).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' });
}

export function hydrationFactorValue(value: string | number | null | undefined) {
  return parseOptionalDecimal(value) ?? 1;
}

export function hydrationFactorLabel(value: string | number | null | undefined) {
  return `${hydrationFactorValue(value).toFixed(2)}x hydration`;
}

export function hydrationBadgeClass(value: string | number | null | undefined) {
  const factor = hydrationFactorValue(value);
  if (factor > 1) {
    return 'bg-emerald-100 text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:ring-emerald-900/80';
  }

  if (factor < 1) {
    return 'bg-amber-100 text-amber-700 ring-1 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-900/80';
  }

  return 'bg-cyan-100 text-cyan-700 ring-1 ring-cyan-200 dark:bg-cyan-950/60 dark:text-cyan-200 dark:ring-cyan-900/80';
}
