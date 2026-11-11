import type { ReactNode } from 'react';
import { SegmentedControl } from './SegmentedControl';
import { t } from '@/lib/i18n/t';

/**
 * Analytics period switch. Props: value, onChange, custom.
 * `options` replaces the weekly / monthly / yearly default (Admin Analytics uses day presets).
 * `custom` is shown when the value is `custom`. Passing it adds that choice.
 */
export interface PeriodOption {
  value: string;
  label: string;
}

const DEFAULT_PERIODS: PeriodOption[] = [
  { value: 'weekly', get label() { return t('kit.period_picker.weekly'); } },
  { value: 'monthly', get label() { return t('kit.period_picker.monthly'); } },
  { value: 'yearly', get label() { return t('kit.period_picker.yearly'); } },
];

function withCustom(options: PeriodOption[], custom: ReactNode | undefined): PeriodOption[] {
  if (custom === undefined || custom === null) {
    return options;
  }
  if (options.some((option) => option.value === 'custom')) {
    return options;
  }

  return [...options, { value: 'custom', label: t('kit.period_picker.custom') }];
}

export function PeriodPicker({
  value,
  onChange,
  custom,
  options = DEFAULT_PERIODS,
}: {
  value: string;
  onChange: (value: string) => void;
  custom?: ReactNode;
  options?: PeriodOption[];
}) {
  return (
    <div className="flex flex-wrap items-end gap-3">
      <SegmentedControl label={t('kit.app.common_period_picker.period')} value={value} options={withCustom(options, custom)} onChange={onChange} />
      {value === 'custom' && custom !== undefined && custom !== null ? custom : null}
    </div>
  );
}
