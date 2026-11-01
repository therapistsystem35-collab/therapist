import { cn } from '../../lib/cn';
import { formatNumber } from '../../lib/format';

/**
 * CharLimitHint — React port of resources/views/components/ui/char-limit-hint.blade.php.
 *   p.mh-field-hint[.mh-field-hint--warn (≥90%) | .mh-field-hint--limit (≥max)] aria-live=polite  "n / max"
 * Length counts characters like PHP mb_strlen (code points), not UTF-16 units.
 */
export function CharLimitHint({ value = '', max = 255, className }: { value?: string; max?: number; className?: string }) {
  const length = Array.from(value ?? '').length;
  const maxLength = Math.max(1, Math.trunc(max));
  const isNearLimit = length >= Math.floor(maxLength * 0.9);
  const isAtLimit = length >= maxLength;

  return (
    <p className={cn('mh-field-hint', isNearLimit && !isAtLimit && 'mh-field-hint--warn', isAtLimit && 'mh-field-hint--limit', className)} aria-live="polite">
      {`${formatNumber(length)} / ${formatNumber(maxLength)}`}
    </p>
  );
}
