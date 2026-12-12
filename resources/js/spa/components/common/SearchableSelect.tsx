import { useCallback } from 'react';
import { onFlagError, optionMatchesQuery } from '@/lib/phone';
import { Combobox } from './Combobox';

/**
 * Shared core of FlagSearchableSelect, on Combobox.
 * This file only picks the option key, the search rule, and how a flag, dial code or name renders.
 */
export interface SearchableOption {
  name: string;
  label?: string;
  meta?: string;
  dial?: string;
  flag?: string;
  pinned?: boolean;
  searchText?: string;
}

interface SearchableSelectProps<T extends SearchableOption> {
  options: T[];
  valueKey: keyof T & string;
  value: string;
  onChange: (option: T) => void;
  renderDial?: boolean;
  placeholder: string;
  searchPlaceholder: string;
  disabled?: boolean;
  invalid?: boolean;
  ariaLabel?: string;
  /** Start with the list open (a picker that was just revealed by a button). */
  defaultOpen?: boolean;
}

function Flag({ option }: { option: SearchableOption }) {
  return <img className="h-4 w-6 shrink-0 rounded-xs object-cover" src={option.flag} alt={option.name} loading="lazy" decoding="async" onError={onFlagError} />;
}

export function SearchableSelect<T extends SearchableOption>({
  options,
  valueKey,
  value,
  onChange,
  renderDial = false,
  placeholder,
  searchPlaceholder,
  disabled = false,
  invalid = false,
  ariaLabel,
  defaultOpen = false,
}: SearchableSelectProps<T>) {
  const getKey = useCallback((option: T) => String(option[valueKey]), [valueKey]);

  return (
    <Combobox
      options={options}
      getKey={getKey}
      value={value}
      onChange={onChange}
      matches={optionMatchesQuery}
      isPinned={(option) => Boolean(option.pinned)}
      placeholder={placeholder}
      searchPlaceholder={searchPlaceholder}
      disabled={disabled}
      invalid={invalid}
      defaultOpen={defaultOpen}
      aria-label={ariaLabel}
      renderValue={(option) => (
        <>
          <Flag option={option} />
          {renderDial ? <span>{`+${option.dial ?? ''}`}</span> : <span className="truncate">{option.name}</span>}
        </>
      )}
      renderOption={(option) => (
        <>
          <Flag option={option} />
          <span className="min-w-0 flex-1 truncate">{option.name}</span>
          {renderDial && <span className="text-label text-muted-foreground">{`+${option.dial ?? ''}`}</span>}
        </>
      )}
    />
  );
}
