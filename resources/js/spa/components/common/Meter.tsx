import type { ReactNode } from 'react';
import { Text } from '@/components/common/Text';
import { Progress } from '@/components/ui/progress';
import { cn } from '@/lib/cn';

export type MeterTone = 'primary' | 'success' | 'warning' | 'danger' | 'volume' | 'closed';

/** Track and fill per tone; the fill is ui/progress's indicator slot. */
const TONE: Record<MeterTone, string> = {
  primary: '',
  success: 'bg-success/20 *:data-[slot=progress-indicator]:bg-success',
  warning: 'bg-warning/20 *:data-[slot=progress-indicator]:bg-warning',
  danger: 'bg-destructive/20 *:data-[slot=progress-indicator]:bg-destructive',
  /** Neutral grey track with the Analytics volume colour (--chart-volume), and the closed-cases colour. */
  volume: 'bg-muted *:data-[slot=progress-indicator]:bg-(--chart-volume)',
  closed: 'bg-muted *:data-[slot=progress-indicator]:bg-(--chart-closed)',
};

const SIZE = { sm: 'h-1.5', md: 'h-2', lg: 'h-2.5' } as const;

/**
 * Usage or progress bar on shadcn's Progress (role="progressbar").
 * `value` is a percent (clamped to 0–100). `valueText` is what a screen reader hears
 * when the raw numbers say more than the percent (for example "3 of 10").
 * `tone` colors a status (storage full → danger), or `volume` / `closed` for the Analytics bar lists; `size="sm"` is the thin bar inside a table cell and `lg` the 10px bar of a bar list.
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

/** A meter with its figure beside it (a table cell: "42%"). The cell keeps 8rem so the bars of a column are as long as each other. */
export function MeterValue({ value, label, valueText, tone, size, children }: { value: number; label: string; valueText?: string; tone?: MeterTone; size?: keyof typeof SIZE; children?: ReactNode }) {
  return (
    <div className="flex min-w-32 items-center gap-2">
      <Meter value={value} label={label} valueText={valueText} tone={tone} size={size} />
      <Text as="span" tone="inherit">{children}</Text>
    </div>
  );
}
