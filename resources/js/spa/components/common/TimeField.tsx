import { Input } from '@/components/common/Input';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { useT } from '@/lib/i18n/I18nProvider';

export type TimePeriod = 'AM' | 'PM';

export interface TimeValue {
  hour: string;
  minute: string;
  period: TimePeriod;
}

export interface TimeFieldProps {
  /** `Field` passes its id here: it goes on the hour box, so the label points at the first control. */
  id?: string;
  value: TimeValue;
  onChange: (patch: Partial<TimeValue>) => void;
  disabled?: boolean;
  invalid?: boolean;
  'aria-describedby'?: string;
  'aria-invalid'?: boolean | 'true' | 'false';
}

/** Hour, minute and AM / PM on one non-wrapping row. The value stays plain strings. */
export function TimeField({ id, value, onChange, disabled = false, invalid = false, 'aria-describedby': describedBy }: TimeFieldProps) {
  const { t } = useT();
  const base = id ?? 'time-field';

  // Input is w-full; fixed shells keep the boxes narrow, and the row never wraps so AM/PM stays beside them.
  return (
    <div className="flex min-w-0 flex-nowrap items-center gap-1.5">
      <div className="w-12 shrink-0">
        <Input
          id={base}
          type="text"
          inputMode="numeric"
          maxLength={2}
          placeholder="9"
          aria-label={t('kit.time_field.hour')}
          aria-describedby={describedBy}
          invalid={invalid}
          disabled={disabled}
          value={value.hour}
          onChange={(event) => onChange({ hour: event.target.value })}
        />
      </div>
      <span aria-hidden="true">:</span>
      <div className="w-12 shrink-0">
        <Input
          id={`${base}-minute`}
          type="text"
          inputMode="numeric"
          maxLength={2}
          placeholder="00"
          aria-label={t('kit.time_field.minute')}
          invalid={invalid}
          disabled={disabled}
          value={value.minute}
          onChange={(event) => onChange({ minute: event.target.value })}
        />
      </div>
      <div className="min-w-0 shrink">
        <SegmentedControl
          label={t('kit.time_field.am_or_pm')}
          value={value.period}
          onChange={(period) => onChange({ period: period as TimePeriod })}
          options={(['AM', 'PM'] as const).map((period) => ({ value: period, label: period === 'AM' ? t('kit.time_field.am') : t('kit.time_field.pm') }))}
        />
      </div>
    </div>
  );
}
