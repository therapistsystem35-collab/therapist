import type { ReactNode } from 'react';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { ChevronDownIcon } from '@/components/common/icons';
import { cn } from '@/lib/cn';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { directionOf } from '@/lib/i18n/translator';

/*
 * The Filament modal's choice cells (public/css/filament/form-modal.css .form-modal-choice*): a grid of equal
 * cells, one selected, in five layouts. Distinct from SegmentedControl, the small view switch. The grid
 * columns follow the physio modal's container width (@container/modal, see FormModal frame="physio").
 */
export type SegmentedChoiceOption = {
  value: string;
  label: ReactNode;
  /** Severity tone: the selected cell wears this tone's fill, text and outline. */
  tone?: 'mild' | 'moderate' | 'severe';
  disabled?: boolean;
  /** Renders a native select (the clinic location) inside the cell instead of a button; interacting selects the option. */
  select?: {
    id?: string;
    /** The aria-label of the select. */
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
  };
};

export type SegmentedChoiceLayout = 'grid' | 'quad' | 'pair' | 'severity' | 'time-period';

const LAYOUT: Record<SegmentedChoiceLayout, string> = {
  grid: 'grid-cols-2 gap-x-[0.65rem] gap-y-[0.55rem] @min-[25rem]/modal:grid-cols-3',
  quad: 'grid-cols-2 gap-[0.4rem] @min-[32rem]/modal:grid-cols-4',
  pair: 'grid-cols-2 gap-[0.35rem]',
  severity: 'grid-cols-3 gap-[0.35rem]',
  'time-period': 'grid-cols-2 gap-[0.35rem]',
};

const CELL =
  'h-auto w-full min-w-0 rounded-[0.6rem] border border-choice-border bg-choice px-[0.4rem] py-[0.55rem] text-center text-[0.78rem] leading-[1.3] font-semibold whitespace-normal text-choice-foreground transition-colors hover:bg-choice-hover hover:text-choice-hover-foreground focus-visible:ring-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary data-[state=on]:border-choice-selected-border data-[state=on]:bg-choice-selected data-[state=on]:font-bold data-[state=on]:text-choice-selected-foreground';

const CELL_SIZE: Record<SegmentedChoiceLayout, string> = {
  grid: '',
  quad: 'min-h-9 rounded-[0.5rem] px-1 py-[0.32rem] text-[0.72rem] leading-[1.2]',
  pair: 'flex h-10 items-center justify-center px-2 text-[0.8125rem] leading-none',
  severity: 'min-h-10 p-[0.35rem] text-xs',
  'time-period': 'min-h-10 px-2 py-[0.35rem] text-[0.8125rem]',
};

const TONE = {
  mild: 'data-[state=on]:border-severity-mild-border data-[state=on]:bg-severity-mild data-[state=on]:text-severity-mild-foreground focus-visible:outline-severity-mild-border',
  moderate:
    'data-[state=on]:border-severity-moderate-border data-[state=on]:bg-severity-moderate data-[state=on]:text-severity-moderate-foreground focus-visible:outline-severity-moderate-border',
  severe:
    'data-[state=on]:border-severity-severe-border data-[state=on]:bg-severity-severe data-[state=on]:text-severity-severe-foreground focus-visible:outline-severity-severe-border',
} as const;

/** The select inside a `select` cell: transparent and centered, with a chevron laid over its end edge. */
const CELL_SELECT =
  'h-full w-full min-w-0 appearance-none bg-transparent ps-2 pe-7 text-center text-[0.8125rem] font-semibold text-control-quiet-foreground outline-none data-[selected=true]:text-choice-selected-foreground';

export function SegmentedChoice({
  label,
  value,
  onChange,
  options,
  layout = 'grid',
  allowDeselect = false,
  invalid = false,
  id,
}: {
  /** The aria-label of the group. */
  label: string;
  value: string | null;
  onChange: (value: string | null) => void;
  options: SegmentedChoiceOption[];
  layout?: SegmentedChoiceLayout;
  /** Clicking the selected cell again clears it (severity). */
  allowDeselect?: boolean;
  invalid?: boolean;
  id?: string;
}) {
  const { locale } = useLocale();

  return (
    <ToggleGroup
      id={id}
      type="single"
      spacing={1}
      rovingFocus
      dir={directionOf(locale)}
      aria-label={label}
      aria-invalid={invalid ? 'true' : undefined}
      value={value ?? ''}
      onValueChange={(next) => {
        if (next !== '') {
          onChange(next);
        } else if (allowDeselect) {
          onChange(null);
        }
      }}
      className={cn('grid w-full rounded-none', LAYOUT[layout], invalid && 'rounded-xl p-[0.4rem] ring-2 ring-destructive/22')}
    >
      {options.map((option) => {
        const selected = value === option.value;
        const cell = cn(CELL, CELL_SIZE[layout], option.tone !== undefined && TONE[option.tone]);

        if (option.select !== undefined) {
          const { select } = option;

          return (
            <div
              key={option.value}
              data-slot="segmented-choice-control"
              data-state={selected ? 'on' : 'off'}
              onFocus={() => onChange(option.value)}
              onChange={() => onChange(option.value)}
              className={cn(cell, 'relative overflow-hidden p-0')}
            >
              <select
                id={select.id}
                aria-label={select.label}
                data-selected={selected}
                className={CELL_SELECT}
                value={select.value}
                onChange={(event) => select.onChange(event.target.value)}
              >
                {select.options.map((choice) => (
                  <option key={choice.value} value={choice.value}>
                    {choice.label}
                  </option>
                ))}
              </select>
              <ChevronDownIcon aria-hidden="true" className="pointer-events-none absolute end-[0.45rem] top-1/2 size-[0.95rem] -translate-y-1/2 text-control-quiet-foreground" />
            </div>
          );
        }

        return (
          <ToggleGroupItem key={option.value} value={option.value} disabled={option.disabled} className={cell}>
            {option.label}
          </ToggleGroupItem>
        );
      })}
    </ToggleGroup>
  );
}
