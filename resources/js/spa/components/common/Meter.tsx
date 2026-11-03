import { Progress } from '@/components/ui/progress';

/**
 * Usage or progress bar on shadcn's Progress (role="progressbar").
 * `value` is a percent (clamped to 0–100). `valueText` is what a screen reader hears
 * when the raw numbers say more than the percent (for example "3 of 10").
 */
export function Meter({ value, label, valueText }: { value: number; label: string; valueText?: string }) {
  const percent = Math.max(0, Math.min(100, Number.isFinite(value) ? value : 0));

  return <Progress value={percent} aria-label={label} aria-valuetext={valueText} />;
}
