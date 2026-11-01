import { useMemo } from 'react';
import { FlagSearchableSelect } from './FlagSearchableSelect';
import type { PhoneCountryOption } from '../../lib/phone';

/**
 * NationalitySelect — React port of resources/views/components/nationality-select.blade.php.
 * The stored value is the nationality NAME (e.g. "Lebanese"), exactly like the Blade which writes
 * `option.name` into the Livewire model. Options = NationalityHelper::options() (Lebanese pinned first).
 *
 *   div#{id}.nationality-select > FlagSearchableSelect (no dial)
 */
export interface NationalitySelectProps {
  id: string;
  options: PhoneCountryOption[];
  value: string | null | undefined;
  onChange: (nationalityName: string) => void;
  buttonClass?: string;
  placeholder?: string;
}

export function NationalitySelect({ id, options, value, onChange, buttonClass = '', placeholder = 'Select nationality' }: NationalitySelectProps) {
  const selectedIso = useMemo(() => {
    const needle = String(value ?? '').trim().toLowerCase();
    if (!needle) {
      return '';
    }
    return options.find((option) => option.name.toLowerCase() === needle || option.iso.toLowerCase() === needle)?.iso ?? '';
  }, [options, value]);

  return (
    <div id={id} className="nationality-select">
      <FlagSearchableSelect
        options={options}
        selectedIso={selectedIso}
        onSelect={(option) => onChange(option.name)}
        buttonClass={buttonClass}
        placeholder={placeholder}
      />
    </div>
  );
}
