import { SearchableSelect } from './SearchableSelect';
import type { PhoneCountryOption } from '@/lib/phone';
import { useT } from '@/lib/i18n/I18nProvider';

/**
 * FlagSearchableSelect — searchable country picker with flags. Selection by ISO code.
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
  /** The picker's accessible name, for a picker with no visible label of its own (the phone dial code). */
  label?: string;
  /** Start with the list open (a picker that was just revealed by a button). */
  defaultOpen?: boolean;
}

export function FlagSearchableSelect({ options, selectedIso, onSelect, renderDial = false, placeholder, disabled = false, invalid = false, label, defaultOpen = false }: FlagSearchableSelectProps) {
  const { t } = useT();
  placeholder ??= t('kit.select');
  return (
    <SearchableSelect
      options={options}
      valueKey="iso"
      value={selectedIso}
      onChange={onSelect}
      renderDial={renderDial}
      placeholder={placeholder}
      searchPlaceholder={t('kit.search')}
      disabled={disabled}
      invalid={invalid}
      ariaLabel={label}
      defaultOpen={defaultOpen}
    />
  );
}
