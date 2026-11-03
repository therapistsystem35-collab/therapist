import { SearchableSelect } from './SearchableSelect';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * TimezoneSelect — searchable IANA timezone picker. Options = App\Domains\Appointments\Support\TherapistTimezone::comboboxOptions():
 * { id: IANA, label: "City, Country (GMT+3)", name: "City, Country", meta: "GMT+3", iso, flag, searchText }.
 */
export interface TimezoneOption {
  id: string;
  label: string;
  name: string;
  meta: string;
  iso: string;
  flag: string;
  searchText: string;
}

export interface TimezoneSelectProps {
  options: TimezoneOption[];
  value: string;
  onChange: (id: string, option: TimezoneOption) => void;
  placeholder?: string;
  searchPlaceholder?: string;
  disabled?: boolean;
  invalid?: boolean;
}

export function TimezoneSelect({
  options,
  value,
  onChange,
  placeholder,
  searchPlaceholder,
  disabled = false,
  invalid = false,
}: TimezoneSelectProps) {
  const { t } = useT();
  placeholder ??= t('kit.select_time_zone');
  searchPlaceholder ??= t('kit.search_country_city');
  return (
    <SearchableSelect
      variant="timezone"
      options={options}
      valueKey="id"
      value={value}
      onChange={(option) => onChange(option.id, option)}
      placeholder={placeholder}
      searchPlaceholder={searchPlaceholder}
      disabled={disabled}
      invalid={invalid}
    />
  );
}
