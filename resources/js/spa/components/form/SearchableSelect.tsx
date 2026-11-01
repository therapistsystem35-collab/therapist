import { useEffect, useMemo, useRef, useState } from 'react';
import { useClickOutside, useEscapeKey } from '../../lib/overlay';
import { onFlagError, optionMatchesQuery } from '../../lib/phone';
import { controlClass } from '../ui/control';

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
    <div className="relative w-full" ref={rootRef}>
      <button
        type="button"
        className={`${controlClass} flex items-center justify-between`}
        disabled={disabled}
        aria-invalid={invalid || undefined}
        onClick={toggle}
        aria-expanded={isTimezone ? (open ? 'true' : 'false') : undefined}
        aria-haspopup={isTimezone ? 'listbox' : undefined}
      >
        {selected ? (
          <span className="flex min-w-0 items-center gap-2">
            {(!isTimezone || selected.flag) && (
              <img className="h-4 w-6 shrink-0 rounded-sm object-cover" src={selected.flag} alt={selected.name} loading="lazy" decoding="async" onError={onFlagError} />
            )}
            {isTimezone ? (
              <span className="truncate">{selected.label}</span>
            ) : renderDial ? (
              <span>{`+${selected.dial ?? ''}`}</span>
            ) : (
              <span className="truncate">{selected.name}</span>
            )}
          </span>
        ) : (
          <span className="text-muted">{placeholder}</span>
        )}
      </button>

      {open && (
        <div className="absolute z-50 mt-1 max-h-64 w-full overflow-auto rounded-control border border-border bg-surface shadow-card" ref={panelRef}>
          <input
            ref={searchRef}
            type="search"
            className={`${controlClass} rounded-none border-0 border-b`}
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
          <div>
            {filtered.map((option) => (
              <button
                key={String(option[valueKey])}
                type="button"
                className={`flex w-full items-center gap-2 px-3 py-2 text-left text-control hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,var(--color-surface))] ${!isTimezone && showPinnedDivider(option) ? 'border-b border-border' : ''}`}
                aria-selected={isTimezone ? String(option[valueKey]) === value : undefined}
                onClick={() => choose(option)}
              >
                {(!isTimezone || option.flag) && (
                  <img className="h-4 w-6 shrink-0 rounded-sm object-cover" src={option.flag} alt={option.name} loading="lazy" decoding="async" onError={onFlagError} />
                )}
                <span className="min-w-0 flex-1 truncate">{option.name}</span>
                {isTimezone ? (
                  <span className="text-label text-muted">{option.meta}</span>
                ) : (
                  renderDial && <span className="text-label text-muted">{`+${option.dial ?? ''}`}</span>
                )}
              </button>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
