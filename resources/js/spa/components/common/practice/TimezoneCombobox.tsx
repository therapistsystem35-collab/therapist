import { useCallback } from 'react';
import { Combobox } from '@/components/common/Combobox';

export interface TimezoneOption {
  id: string;
  label: string;
}

/**
 * The practice time zone picker: a searchable list of "City, Country (GMT+3)" labels. The search matches the label and the
 * zone id, so "Beirut", "Lebanon" and "Asia/Beirut" all find it. Takes the server's `{ id: label }` map.
 */
export function TimezoneCombobox({ id, zones, value, onChange, placeholder, searchPlaceholder, invalid = false, 'aria-describedby': describedBy }: {
  id?: string;
  zones: Record<string, string>;
  value: string;
  onChange: (zone: string) => void;
  placeholder: string;
  searchPlaceholder: string;
  invalid?: boolean;
  'aria-describedby'?: string;
}) {
  const options: TimezoneOption[] = Object.entries(zones).map(([zone, label]) => ({ id: zone, label }));
  const matches = useCallback((option: TimezoneOption, query: string) => option.label.toLowerCase().includes(query) || option.id.toLowerCase().includes(query), []);

  return (
    <Combobox
      id={id}
      options={options}
      getKey={(option) => option.id}
      value={value}
      onChange={(option) => onChange(option.id)}
      matches={matches}
      renderValue={(option) => <span className="truncate">{option.label}</span>}
      renderOption={(option) => <span className="min-w-0 flex-1 truncate">{option.label}</span>}
      placeholder={placeholder}
      searchPlaceholder={searchPlaceholder}
      invalid={invalid}
      aria-describedby={describedBy}
    />
  );
}
