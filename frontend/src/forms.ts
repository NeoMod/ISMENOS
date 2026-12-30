import { toApiError } from './api';

export type FieldErrors = Record<string, string>;

export function clearFieldErrors(target: { value: FieldErrors }) {
  target.value = {};
}

export function setFieldError(target: { value: FieldErrors }, field: string, message: string) {
  target.value = {
    ...target.value,
    [field]: message,
  };
}

export function clearFieldError(target: { value: FieldErrors }, field: string) {
  if (!(field in target.value)) {
    return;
  }

  const next = { ...target.value };
  delete next[field];
  target.value = next;
}

export function textValue(value: unknown): string {
  if (typeof value === 'string') {
    return value;
  }

  if (value === null || value === undefined) {
    return '';
  }

  return String(value);
}

export function parseOptionalMl(value: unknown): number | null {
  const text = textValue(value).trim();
  if (text === '') {
    return null;
  }

  const parsed = Number(text);
  return Number.isFinite(parsed) ? parsed : null;
}

export function parseOptionalDecimal(value: unknown): number | null {
  const text = textValue(value).trim().replace(',', '.');
  if (text === '') {
    return null;
  }

  const parsed = Number(text);
  return Number.isFinite(parsed) ? parsed : null;
}

export function normalizedId(value: unknown): number | null {
  const parsed = Number(value);
  return Number.isFinite(parsed) ? parsed : null;
}

export function flagValue(value: unknown): boolean {
  if (typeof value === 'boolean') {
    return value;
  }

  if (typeof value === 'string') {
    const normalized = value.trim().toLowerCase();
    if (normalized === 'true') {
      return true;
    }

    if (normalized === 'false' || normalized === '') {
      return false;
    }
  }

  return Number(value) === 1;
}

export function pregMatch(value: string, pattern: string): boolean {
  return new RegExp(pattern).test(value);
}

export function errorMessage(caught: unknown, fallback = 'Something went wrong. Try again.'): string {
  const error = toApiError(caught);
  return error.message || fallback;
}

export function errorDetail(caught: unknown): string {
  return toApiError(caught).detail.toLowerCase();
}
