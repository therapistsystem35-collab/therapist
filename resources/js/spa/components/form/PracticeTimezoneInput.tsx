import { TimezoneSelect, type TimezoneOption } from './TimezoneSelect';

/**
 * PracticeTimezoneInput — React port of resources/views/components/practice-timezone-input.blade.php
 * (Physio Settings practice timezone). Empty value falls back to TherapistTimezone::DEFAULT.
 *
 *   div#{id}.timezone-select.nationality-select > TimezoneSelect
 */
export const DEFAULT_PRACTICE_TIMEZONE = 'Asia/Beirut';

export interface PracticeTimezoneInputProps {
  id: string;
  options: TimezoneOption[];
  value: string | null | undefined;
  onChange: (id: string) => void;
  disabled?: boolean;
  invalid?: boolean;
  placeholder?: string;
  searchPlaceholder?: string;
}

export function PracticeTimezoneInput({ id, options, value, onChange, disabled = false, invalid = false, placeholder, searchPlaceholder }: PracticeTimezoneInputProps) {
  const selectedId = value && value.trim() !== '' ? value : DEFAULT_PRACTICE_TIMEZONE;

  return (
    <div id={id} className="timezone-select nationality-select">
      <TimezoneSelect
        options={options}
        value={selectedId}
        onChange={(timezoneId) => onChange(timezoneId)}
        placeholder={placeholder}
        disabled={disabled}
        invalid={invalid}
        searchPlaceholder={searchPlaceholder}
      />
    </div>
  );
}
