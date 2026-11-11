import { useId, useState } from 'react';
import { Button } from '@/components/common/Button';
import { DatePicker } from '@/components/common/DatePicker';
import { Field } from '@/components/common/Field';
import { PeriodPicker, type PeriodOption } from '@/components/common/PeriodPicker';
import { useT } from '@/lib/i18n/I18nProvider';

export interface DateRange {
  from: string;
  to: string;
}

export interface DateRangeFilterProps {
  /** The chosen period: one of the presets, or `custom`. */
  value: string;
  /** A preset applies at once, as the rules require. Choosing `custom` only opens the range inputs. */
  onChange: (period: string) => void;
  /** Replaces the weekly / monthly / yearly presets (Admin Analytics uses day presets). */
  options?: PeriodOption[];
  /** The range that is applied now. The draft in the inputs starts from it. */
  range: DateRange;
  /** A custom range needs Apply. Called with a complete, ordered range only. */
  onRange: (range: DateRange) => void;
  /** Clear dates: the page returns to its default preset. */
  onClear: () => void;
}

/**
 * Period presets plus a custom date range. Presets apply at once; a custom range waits for Apply, and Apply stays
 * off until both dates are set and `from` is not after `to`. Replaces the From / To / Apply / Clear row that eight
 * pages built by hand.
 */
export function DateRangeFilter({ value, onChange, options, range, onRange, onClear }: DateRangeFilterProps) {
  const { t } = useT();
  const base = useId();
  const [draft, setDraft] = useState(range);
  const [seen, setSeen] = useState(range);

  // The applied range changed from outside (Clear, a link): the inputs follow it.
  if (range.from !== seen.from || range.to !== seen.to) {
    setSeen(range);
    setDraft(range);
  }

  const complete = draft.from !== '' && draft.to !== '';
  const ordered = complete && draft.from <= draft.to;

  return (
    <PeriodPicker
      value={value}
      onChange={onChange}
      options={options}
      custom={
        <>
          <div className="w-44 min-w-0">
            <Field id={`${base}-from`} label={t('kit.date_range.from')} error={complete && !ordered ? t('kit.date_range.order') : null}>
              <DatePicker id={`${base}-from`} value={draft.from} max={draft.to || undefined} onChange={(from) => setDraft({ ...draft, from })} />
            </Field>
          </div>
          <div className="w-44 min-w-0">
            <Field id={`${base}-to`} label={t('kit.date_range.to')}>
              <DatePicker id={`${base}-to`} value={draft.to} min={draft.from || undefined} onChange={(to) => setDraft({ ...draft, to })} />
            </Field>
          </div>
          <Button variant="secondary" disabled={!ordered} onClick={() => onRange(draft)}>
            {t('kit.date_range.apply')}
          </Button>
          <Button variant="ghost" onClick={onClear}>
            {t('kit.date_range.clear')}
          </Button>
        </>
      }
    />
  );
}
