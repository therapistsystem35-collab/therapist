import { useCallback } from 'react';
import { onFlagError, optionMatchesQuery } from '@/lib/phone';
import { Combobox } from './Combobox';

/**
 * Shared core of FlagSearchableSelect (variant "flag") and TimezoneSelect (variant "timezone"), on Combobox.
 * This file only picks the option key, the search rule, and how a flag, dial code, name, or timezone renders.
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
  variant: 'flag' | 'timezone';
  options: T[];
  valueKey: keyof T & string;
  value: string;
  onChange: (option: T) => void;
  renderDial?: boolean;
  placeholder: string;
  searchPlaceholder: string;
  disabled?: boolean;
  invalid?: boolean;
}

function Flag({ option }: { option: SearchableOption }) {
  return <img className="h-4 w-6 shrink-0 rounded-xs object-cover" src={option.flag} alt={option.name} loading="lazy" decoding="async" onError={onFlagError} />;
}

export function SearchableSelect<T extends SearchableOption>({
  variant,
  options,
  valueKey,
  value,
  onChange,
  renderDial = false,
  placeholder,
  searchPlaceholder,
  disabled = false,
  invalid = false,
}: SearchableSelectProps<T>) {
  const isTimezone = variant === 'timezone';
  const getKey = useCallback((option: T) => String(option[valueKey]), [valueKey]);
  const showFlag = (option: T) => !isTimezone || Boolean(option.flag);

  return (
    <Combobox
      options={options}
      getKey={getKey}
      value={value}
      onChange={onChange}
      matches={optionMatchesQuery}
      isPinned={isTimezone ? undefined : (option) => Boolean(option.pinned)}
      placeholder={placeholder}
      searchPlaceholder={searchPlaceholder}
      disabled={disabled}
      invalid={invalid}
      renderValue={(option) => (
        <>
          {showFlag(option) && <Flag option={option} />}
          {isTimezone ? (
            <span className="truncate">{option.label}</span>
          ) : renderDial ? (
            <span>{`+${option.dial ?? ''}`}</span>
          ) : (
            <span className="truncate">{option.name}</span>
          )}
        </>
      )}
      renderOption={(option) => (
        <>
          {showFlag(option) && <Flag option={option} />}
          <span className="min-w-0 flex-1 truncate">{option.name}</span>
          {isTimezone ? (
            <span className="text-label text-muted-foreground">{option.meta}</span>
          ) : (
            renderDial && <span className="text-label text-muted-foreground">{`+${option.dial ?? ''}`}</span>
          )}
        </>
      )}
    />
  );
}
