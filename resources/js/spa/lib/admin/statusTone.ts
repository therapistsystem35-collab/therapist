import type { BadgeTone } from '@/components/common/Badge';

const TONES: Record<string, BadgeTone> = {
  success: 'success',
  warning: 'warning',
  danger: 'danger',
  info: 'info',
  primary: 'primary',
  gray: 'neutral',
  neutral: 'neutral',
};

/** Maps the server's badge variant string to a Badge tone. Anything unknown gets `fallback` (default `neutral`). */
export function statusTone(variant: string | null | undefined, fallback: BadgeTone = 'neutral'): BadgeTone {
  return (variant !== null && variant !== undefined && Object.hasOwn(TONES, variant) ? TONES[variant] : undefined) ?? fallback;
}
