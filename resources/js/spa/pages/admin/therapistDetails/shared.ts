import type { FormModalState } from '@/lib/hooks/useFormModal';

export type FormParts<TFields> = Pick<FormModalState<TFields, unknown>, 'open' | 'fields' | 'set' | 'errors' | 'modal'>;

export function textOf(value: unknown): string {
  if (value && typeof value === 'object' && 'text' in value) return String((value as { text: string }).text);
  return String(value ?? '');
}

export function subTone(status: string): 'success' | 'neutral' | 'danger' {
  if (status === 'Active') return 'success';
  if (status === 'Trial' || status === 'None') return 'neutral';
  return 'danger';
}
