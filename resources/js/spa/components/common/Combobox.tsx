import { useMemo, useState, type ReactNode } from 'react';
import { Button as UiButton } from '@/components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList, CommandSeparator } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/cn';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_FIELD_TRIGGER } from '@/components/ui/adminLooks';
import { CheckIcon, ChevronsUpDownIcon } from './icons';
import { useT } from '@/lib/i18n/I18nProvider';

const WIDTH = { full: 'w-full', sm: 'w-56', md: 'w-64' } as const;

/** A standard option row: optional leading media, the title, and an optional muted second line (phone, role, email). */
export function ComboboxOption({ title, meta, leading }: { title: ReactNode; meta?: ReactNode; leading?: ReactNode }) {
  const text = (
    <span className="flex min-w-0 flex-col">
      <span dir="auto" className="truncate">{title}</span>
      {meta !== undefined && meta !== null && meta !== '' ? <span className="truncate text-label text-muted-foreground">{meta}</span> : null}
    </span>
  );
  if (leading === undefined || leading === null || leading === false) {
    return text;
  }

  return (
    <span className="flex min-w-0 items-center gap-2.5">
      <span className="size-8 shrink-0 overflow-hidden rounded-md bg-muted">{leading}</span>
      {text}
    </span>
  );
}

export interface ComboboxProps<T> {
  options: T[];
  /** Unique per option; the selected value and the list item key. */
  getKey: (option: T) => string;
  value: string;
  onChange: (option: T) => void;
  /** The search rule. `query` is trimmed and lower-cased. Omit it when `options` already come filtered (server search). */
  matches?: (option: T, query: string) => boolean;
  /** Every change to the search text, untrimmed, for a server search. */
  onQueryChange?: (query: string) => void;
  /** A server search is in flight: the empty state reads `loadingText`. */
  loading?: boolean;
  loadingText?: string;
  /** Shown on the trigger when `value` is set but its option is not in `options` (a server result from an earlier search). */
  valueLabel?: ReactNode;
  /** Trigger width: fills its box (default), or a fixed toolbar width. */
  width?: 'full' | 'sm' | 'md';
  id?: string;
  'aria-label'?: string;
  'aria-describedby'?: string;
  /** Pinned options are listed first, above a divider, while the search is empty. */
  isPinned?: (option: T) => boolean;
  renderValue: (option: T) => ReactNode;
  renderOption: (option: T) => ReactNode;
  placeholder: string;
  searchPlaceholder: string;
  emptyText?: string;
  /** Shown under the empty text when nothing matches (not while loading): a way out such as "Create". */
  emptyAction?: ReactNode;
  disabled?: boolean;
  invalid?: boolean;
  /** Start with the list open (a field that was just revealed by a button). */
  defaultOpen?: boolean;
  /** A chosen value is being used as a filter: the trigger takes the primary tint. */
  tinted?: boolean;
}

/**
 * Searchable single choice, on shadcn popover + command (cmdk).
 * Type to search, arrow keys move, Enter selects, Esc closes the list only.
 */
export function Combobox<T>({
  options,
  getKey,
  value,
  onChange,
  matches,
  isPinned,
  renderValue,
  renderOption,
  placeholder,
  searchPlaceholder,
  emptyText,
  emptyAction,
  disabled = false,
  invalid = false,
  defaultOpen = false,
  tinted = false,
  onQueryChange,
  loading = false,
  loadingText,
  valueLabel,
  width = 'full',
  id,
  'aria-label': ariaLabel,
  'aria-describedby': ariaDescribedBy,
}: ComboboxProps<T>) {
  const { t } = useT();
  const admin = useAdminKit();
  emptyText ??= t('kit.no_results');
  loadingText ??= t('kit.searching');
  const [open, setOpen] = useState(defaultOpen);
  const [query, setQuery] = useState('');

  const selected = useMemo(() => (value ? (options.find((option) => getKey(option) === value) ?? null) : null), [options, getKey, value]);

  const needle = query.trim().toLowerCase();
  const filtered = useMemo(() => (needle && matches ? options.filter((option) => matches(option, needle)) : options), [options, matches, needle]);
  const pinned = !needle && isPinned ? filtered.filter(isPinned) : [];
  const rest = pinned.length > 0 && isPinned ? filtered.filter((option) => !isPinned(option)) : filtered;

  const search = (next: string) => {
    setQuery(next);
    onQueryChange?.(next);
  };

  const onOpenChange = (next: boolean) => {
    setOpen(next);
    if (next) {
      search('');
    }
  };

  const choose = (option: T) => {
    setOpen(false);
    search('');
    onChange(option);
  };

  const item = (option: T) => {
    const key = getKey(option);

    return (
      <CommandItem key={key} value={key} onSelect={() => choose(option)}>
        {renderOption(option)}
        <CheckIcon aria-hidden="true" className={cn('ms-auto', key === value ? 'opacity-100' : 'opacity-0')} />
      </CommandItem>
    );
  };

  return (
    <Popover modal open={open} onOpenChange={onOpenChange}>
      {/* The same box the pre-Combobox picker had, so flex rows (PhoneCountryInput) size it as before. */}
      <div className={cn('relative', WIDTH[width])}>
        <PopoverTrigger asChild>
          <UiButton
            id={id}
            type="button"
            variant="outline"
            aria-label={ariaLabel}
            aria-describedby={ariaDescribedBy}
            role="combobox"
            aria-expanded={open}
            aria-haspopup="listbox"
            aria-invalid={invalid || undefined}
            disabled={disabled}
            className={cn('w-full justify-between px-3 font-normal', admin && ADMIN_FIELD_TRIGGER, tinted && 'border-primary bg-primary-soft dark:bg-primary-soft')}
          >
            {selected ? (
              <span className="flex min-w-0 items-center gap-2 truncate">{renderValue(selected)}</span>
            ) : value && valueLabel !== undefined ? (
              <span className="flex min-w-0 items-center gap-2 truncate">{valueLabel}</span>
            ) : (
              <span className="truncate text-muted-foreground">{placeholder}</span>
            )}
            <ChevronsUpDownIcon aria-hidden="true" className="opacity-50" />
          </UiButton>
        </PopoverTrigger>
      </div>
      <PopoverContent
        align="start"
        className="w-(--radix-popover-trigger-width) min-w-64 p-0"
        // Window-level Escape listeners (lib/overlay useEscapeKey, the shell page search) must not also act on the Esc that closes the list.
        onEscapeKeyDown={(event) => event.stopPropagation()}
      >
        <Command shouldFilter={false}>
          <CommandInput value={query} onValueChange={search} placeholder={searchPlaceholder} />
          <CommandList className="max-h-64">
            <CommandEmpty>
              {loading ? loadingText : emptyText}
              {loading || !emptyAction ? null : <div className="mt-2 flex justify-center">{emptyAction}</div>}
            </CommandEmpty>
            {pinned.length > 0 && (
              <>
                <CommandGroup>{pinned.map(item)}</CommandGroup>
                <CommandSeparator />
              </>
            )}
            <CommandGroup>{rest.map(item)}</CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
