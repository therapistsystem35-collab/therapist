import { Progress } from '@/components/ui/progress';
import { cn } from '@/lib/cn';

export type MeterTone = 'primary' | 'success' | 'warning' | 'danger';

/** Track and fill per tone; the fill is ui/progress's indicator slot. */
const TONE: Record<MeterTone, string> = {
  primary: '',
  success: 'bg-success/20 *:data-[slot=progress-indicator]:bg-success',
  warning: 'bg-warning/20 *:data-[slot=progress-indicator]:bg-warning',
  danger: 'bg-destructive/20 *:data-[slot=progress-indicator]:bg-destructive',
};

const SIZE = { sm: 'h-1.5', md: 'h-2' } as const;

/**
 * Usage or progress bar on shadcn's Progress (role="progressbar").
 * `value` is a percent (clamped to 0–100). `valueText` is what a screen reader hears
 * when the raw numbers say more than the percent (for example "3 of 10").
 * `tone` colors a status (storage full → danger); `size="sm"` is the thin bar inside a table cell.
 */
export function Meter({
  value,
  label,
  valueText,
  tone = 'primary',
  size = 'md',
}: {
  value: number;
  label: string;
  valueText?: string;
  tone?: MeterTone;
  size?: keyof typeof SIZE;
}) {
  const percent = Math.max(0, Math.min(100, Number.isFinite(value) ? value : 0));

  return <Progress value={percent} aria-label={label} aria-valuetext={valueText} className={cn(SIZE[size], TONE[tone])} />;
}
