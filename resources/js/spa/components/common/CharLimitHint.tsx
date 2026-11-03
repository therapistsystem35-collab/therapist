import { formatNumber } from '@/lib/format';

/** Character count. Warns from 90% and switches to the destructive color at the limit. */
export function CharLimitHint({ value = '', max = 255 }: { value?: string; max?: number }) {
  const length = Array.from(value ?? '').length;
  const maxLength = Math.max(1, Math.trunc(max));
  const isNearLimit = length >= Math.floor(maxLength * 0.9);
  const isAtLimit = length >= maxLength;
  const tone = isAtLimit ? 'text-destructive' : isNearLimit ? 'text-warning' : 'text-muted-foreground';

  return (
    <p data-slot="field-description" className={`text-label ${tone}`} aria-live="polite">
      {`${formatNumber(length)} / ${formatNumber(maxLength)}`}
    </p>
  );
}
