import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Label } from '../Label';

/*
 * The 0 to 10 pain level of a session form (Filament .pcd-pain-slider): the label with the value on the end side,
 * a range input, and a row of tick numbers with the chosen one in accent.
 */

const TICKS = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

export function PainSlider({ id, label, value, onChange, error }: { id: string; label: ReactNode; value: number; onChange: (value: number) => void; error?: string | null }) {
  return (
    <div className="flex min-w-0 flex-col gap-1.5">
      <div className="flex items-center justify-between gap-2">
        <Label htmlFor={id}>{label}</Label>
        <span aria-live="polite" className="text-sm font-bold text-primary tabular-nums">{value}</span>
      </div>
      <input
        id={id}
        type="range"
        min={0}
        max={10}
        step={1}
        value={value}
        aria-valuemin={0}
        aria-valuemax={10}
        aria-valuenow={value}
        aria-invalid={error ? true : undefined}
        onChange={(event) => onChange(Number(event.target.value))}
        className="h-2 w-full cursor-pointer accent-primary max-md:min-h-11"
      />
      <div aria-hidden="true" className="flex justify-between text-[11px] text-faint-foreground tabular-nums">
        {TICKS.map((tick) => (
          <span key={tick} className={cn('w-3 text-center', tick === value && 'font-bold text-primary')}>{tick}</span>
        ))}
      </div>
      {error ? <p role="alert" className="m-0 text-xs text-destructive">{error}</p> : null}
    </div>
  );
}
