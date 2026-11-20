import { ArrowRightIcon, Icon } from '@/components/common/icons';
import { cn } from '@/lib/cn';

export type PainTone = 'mild' | 'moderate' | 'severe';

/** Pain 7 and up is severe, 4 to 6 moderate, below 4 mild; no value, no tone. Re-exported by the case page's caseFormat.ts. */
export function painTone(value: number | null): PainTone | null {
  if (value === null) {
    return null;
  }
  if (value >= 7) {
    return 'severe';
  }

  return value >= 4 ? 'moderate' : 'mild';
}

const TONE_CLASS: Record<PainTone, string> = {
  mild: 'border-severity-mild-border bg-severity-mild text-severity-mild-foreground',
  moderate: 'border-severity-moderate-border bg-severity-moderate text-severity-moderate-foreground',
  severe: 'border-severity-severe-border bg-severity-severe text-severity-severe-foreground',
};

/** A pain value (0 to 10) as a small severity pill; the number is always text, a missing value is a muted dash. */
export function PainLevel({ value }: { value: number | null }) {
  const tone = painTone(value);
  if (tone === null) {
    return <span className="text-muted-foreground">—</span>;
  }

  return <span className={cn('inline-block min-w-7 rounded-full border px-2 py-0.5 text-center text-xs leading-none font-semibold tabular-nums', TONE_CLASS[tone])}>{value}</span>;
}

/** Pain before and after a session: two pills with an arrow between; `label` is the sentence screen readers get. */
export function PainChange({ before, after, label }: { before: number | null; after: number | null; label: string }) {
  return (
    <span className="inline-flex items-center gap-1.5">
      <span className="sr-only">{label}</span>
      <span aria-hidden="true" className="inline-flex items-center gap-1.5">
        <PainLevel value={before} />
        <Icon icon={ArrowRightIcon} mirrored />
        <PainLevel value={after} />
      </span>
    </span>
  );
}
