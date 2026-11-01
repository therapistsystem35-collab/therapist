import { SearchableSelect } from './SearchableSelect';
import type { PhoneCountryOption } from '../../lib/phone';

/**
 * FlagSearchableSelect — React port of resources/views/components/flag-searchable-select.blade.php
 * (`flagSearchableSelect` in public/js/shared/flag-searchable-select.js). Selection by ISO code.
 * `renderDial` shows "+961" (phone) instead of the name (nationality).
 * Options come from the server (PhoneCountryHelper::options() / NationalityHelper::options()).
 */
export interface FlagSearchableSelectProps {
  options: PhoneCountryOption[];
  selectedIso: string;
  onSelect: (option: PhoneCountryOption) => void;
  renderDial?: boolean;
  placeholder?: string;
  disabled?: boolean;
  invalid?: boolean;
}

export function FlagSearchableSelect({ options, selectedIso, onSelect, renderDial = false, placeholder = 'Select', disabled = false, invalid = false }: FlagSearchableSelectProps) {
  return (
    <SearchableSelect
      variant="flag"
      options={options}
      valueKey="iso"
      value={selectedIso}
      onChange={onSelect}
      renderDial={renderDial}
      placeholder={placeholder}
      searchPlaceholder="Search"
      disabled={disabled}
      invalid={invalid}
    />
  );
}
