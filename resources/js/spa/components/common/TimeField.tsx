import { Input } from '@/components/common/Input';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Cluster } from '@/components/common/layout/layout';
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

/** Hour, minute and AM / PM, as the three booking forms each wrote them. The value stays plain strings. */
export function TimeField({ id, value, onChange, disabled = false, invalid = false, 'aria-describedby': describedBy }: TimeFieldProps) {
  const { t } = useT();
  const base = id ?? 'time-field';

  return (
    <Cluster>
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
      <span aria-hidden="true">:</span>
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
      <SegmentedControl
        label={t('kit.time_field.am_or_pm')}
        value={value.period}
        onChange={(period) => onChange({ period: period as TimePeriod })}
        options={(['AM', 'PM'] as const).map((period) => ({ value: period, label: period }))}
      />
    </Cluster>
  );
}
