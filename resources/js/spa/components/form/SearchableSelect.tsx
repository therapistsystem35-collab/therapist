import { useEffect, useMemo, useRef, useState } from 'react';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';
import { onFlagError, optionMatchesQuery } from '../../lib/phone';

/**
 * Shared core of FlagSearchableSelect and TimezoneSelect — port of `searchableSelect()` in
 * public/js/shared/flag-searchable-select.js and the two Blade components that render it:
 *   resources/views/components/flag-searchable-select.blade.php      (variant "flag")
 *   resources/views/components/timezone-searchable-select.blade.php  (variant "timezone")
 *
 *   div.flag-select
 *     button.flag-select__trigger {buttonClass}
 *       span.flag-select__trigger-inner > img.flag-select__flag + (span.flag-select__dial | span.flag-select__name)
 *       | span.flag-select__placeholder
 *     div.flag-select__panel (open) > input.flag-select__search + div.flag-select__options > button.flag-select__option …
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
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const rootRef = useRef<HTMLDivElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);
  const isTimezone = variant === 'timezone';

  const selected = useMemo(
    () => (value ? (options.find((option) => String(option[valueKey]) === value) ?? null) : null),
    [options, valueKey, value],
  );

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    return q ? options.filter((option) => optionMatchesQuery(option, q)) : options;
  }, [options, query]);

  const close = () => {
    setOpen(false);
    if (isTimezone) {
      setQuery('');
    }
  };

  // Blade: @click.outside on the panel. The trigger sits outside the panel, so clicking it while open
  // toggles to closed first, then this handler closes again — same end state as Alpine.
  useClickOutside(panelRef, open, close);
  useEscapeKey(open, close);

  useEffect(() => {
    if (open && isTimezone) {
      searchRef.current?.focus();
    }
  }, [open, isTimezone]);

  const toggle = () => {
    if (isTimezone) {
      // timezoneSearchableSelect.toggle(): reset query + focus search on open
      setOpen((value) => {
        if (!value) {
          setQuery('');
        }
        return !value;
      });
      return;
    }
    // flag variant: plain `open = ! open`
    setOpen((value) => !value);
  };

  const choose = (option: T) => {
    setOpen(false);
    setQuery('');
    onChange(option);
  };

  const showPinnedDivider = (option: T) => !query.trim() && Boolean(option.pinned);

  return (
    <div className="flag-select" ref={rootRef}>
      <button
        type="button"
        className={invalid ? 'flag-select__trigger tm-input is-invalid' : 'flag-select__trigger tm-input'}
        disabled={disabled}
        onClick={toggle}
        aria-expanded={isTimezone ? (open ? 'true' : 'false') : undefined}
        aria-haspopup={isTimezone ? 'listbox' : undefined}
      >
        {selected ? (
          <span className="flag-select__trigger-inner">
            {(!isTimezone || selected.flag) && (
              <img className="flag-select__flag" src={selected.flag} alt={selected.name} loading="lazy" decoding="async" onError={onFlagError} />
            )}
            {isTimezone ? (
              <span className="flag-select__name">{selected.label}</span>
            ) : renderDial ? (
              <span className="flag-select__dial">{`+${selected.dial ?? ''}`}</span>
            ) : (
              <span className="flag-select__name">{selected.name}</span>
            )}
          </span>
        ) : (
          <span className="flag-select__placeholder">{placeholder}</span>
        )}
      </button>

      {open && (
        <div className="flag-select__panel" ref={panelRef}>
          <input
            ref={searchRef}
            type="search"
            className="flag-select__search"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder={searchPlaceholder}
            autoComplete={isTimezone ? 'off' : undefined}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                event.preventDefault();
              }
            }}
          />
          <div className="flag-select__options">
            {filtered.map((option) => (
              <button
                key={String(option[valueKey])}
                type="button"
                className={!isTimezone && showPinnedDivider(option) ? 'flag-select__option flag-select__option--divider-after' : 'flag-select__option'}
                aria-selected={isTimezone ? String(option[valueKey]) === value : undefined}
                onClick={() => choose(option)}
              >
                {(!isTimezone || option.flag) && (
                  <img className="flag-select__flag" src={option.flag} alt={option.name} loading="lazy" decoding="async" onError={onFlagError} />
                )}
                <span className="flag-select__option-main">{option.name}</span>
                {isTimezone ? (
                  <span className="flag-select__option-meta">{option.meta}</span>
                ) : (
                  renderDial && <span className="flag-select__option-meta">{`+${option.dial ?? ''}`}</span>
                )}
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
