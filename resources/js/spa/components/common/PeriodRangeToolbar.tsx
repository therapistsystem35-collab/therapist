import { useId, useState } from 'react';
import { Button } from '@/components/common/Button';
import { DatePicker } from '@/components/common/DatePicker';
import type { DateRange } from '@/components/common/DateRangeFilter';
import type { PeriodOption } from '@/components/common/PeriodPicker';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { useT } from '@/lib/i18n/I18nProvider';

export interface PeriodRangeToolbarProps {
  /** The chosen preset. It reads as active only while no date range is set. */
  value: string;
  /** A preset applies at once, and clears the dates. */
  onChange: (period: string) => void;
  /** Replaces the weekly / monthly / yearly presets. */
  options?: PeriodOption[];
  /** The range that is applied now. The draft in the inputs starts from it. */
  range: DateRange;
  /** Called with a complete, ordered range only. */
  onRange: (range: DateRange) => void;
  /** Clear: the dates go; the page decides what the preset becomes. */
  onClear: () => void;
  /** Shows "Applying…" on Apply while the range loads. */
  applying?: boolean;
}

/**
 * The Analytics toolbar card (Filament's `analytics-toolbar`): a "Period" group of tint pills and a "Date range" group
 * of always-visible From / to / To date pickers with Apply and Clear. The props mirror `DateRangeFilter`, which other
 * pages keep using. Apply stays off until both dates are set and ordered (with an inline error when they are not);
 * Clear shows only while both dates are filled.
 */
export function PeriodRangeToolbar({ value, onChange, options, range, onRange, onClear, applying = false }: PeriodRangeToolbarProps) {
  const { t } = useT();
  const base = useId();
  const [draft, setDraft] = useState(range);
  const [seen, setSeen] = useState(range);

  // The applied range changed from outside: the inputs follow it.
  if (range.from !== seen.from || range.to !== seen.to) {
    setSeen(range);
    setDraft(range);
  }

  const presets: PeriodOption[] = options ?? [
    { value: 'weekly', label: t('kit.period_picker.weekly') },
    { value: 'monthly', label: t('kit.period_picker.monthly') },
    { value: 'yearly', label: t('kit.period_picker.yearly') },
  ];
  const hasDates = draft.from !== '' || draft.to !== '';
  const complete = draft.from !== '' && draft.to !== '';
  const ordered = complete && draft.from <= draft.to;
  const errorId = `${base}-order`;

  return (
    <div className="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-lg border border-border bg-card px-4 py-3">
      <div className="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-6 gap-y-4">
        <div className="flex items-center gap-2 rounded-[10px] border border-border bg-band py-1.5 ps-2.5 pe-2 max-[639px]:flex-wrap @max-[51.9375rem]/insight:w-full">
          <span className="text-[11px] font-semibold tracking-[0.06em] whitespace-nowrap text-muted-foreground uppercase">{t('kit.period_toolbar.period')}</span>
          <SegmentedControl variant="tint" touchBelowInsight label={t('kit.period_toolbar.period')} value={hasDates ? '' : value} options={presets} onChange={onChange} />
        </div>
        <div className="flex flex-wrap items-center gap-2 rounded-[10px] border border-border bg-band py-1.5 ps-2.5 pe-2 @max-[51.9375rem]/insight:[&_button]:min-h-11 @max-[51.9375rem]/insight:[&_button]:text-base any-pointer-coarse:[&_button]:min-h-11 any-pointer-coarse:[&_button]:text-base">
          <span className="text-[11px] font-semibold tracking-[0.06em] whitespace-nowrap text-muted-foreground uppercase">{t('kit.period_toolbar.date_range')}</span>
          <div className="w-36 min-w-0">
            <DatePicker id={`${base}-from`} aria-label={t('kit.period_toolbar.from')} value={draft.from} max={draft.to || undefined} onChange={(from) => setDraft({ ...draft, from })} />
          </div>
          <span className="text-[13px] text-muted-foreground">{t('kit.period_toolbar.separator')}</span>
          <div className="w-36 min-w-0">
            <DatePicker id={`${base}-to`} aria-label={t('kit.period_toolbar.to')} value={draft.to} min={draft.from || undefined} onChange={(to) => setDraft({ ...draft, to })} />
          </div>
          <Button size="sm" disabled={!ordered} busy={applying} busyLabel={t('kit.period_toolbar.applying')} onClick={() => onRange(draft)}>
            {t('kit.period_toolbar.apply')}
          </Button>
          {complete ? (
            <Button
              size="sm"
              variant="ghost"
              aria-label={t('kit.period_toolbar.clear_aria')}
              onClick={() => {
                setDraft({ from: '', to: '' });
                onClear();
              }}
            >
              {t('kit.period_toolbar.clear')}
            </Button>
          ) : null}
        </div>
        {complete && !ordered ? (
          <p id={errorId} role="alert" className="m-0 basis-full text-xs text-destructive">
            {t('kit.date_range.order')}
          </p>
        ) : null}
      </div>
    </div>
  );
}
