import { useMemo, useState, type ReactNode } from 'react';
import { Button as UiButton } from '@/components/ui/button';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList, CommandSeparator } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/cn';
import { CheckIcon, ChevronsUpDownIcon } from './icons';

export interface ComboboxProps<T> {
  options: T[];
  /** Unique per option; the selected value and the list item key. */
  getKey: (option: T) => string;
  value: string;
  onChange: (option: T) => void;
  /** The search rule. `query` is trimmed and lower-cased. */
  matches: (option: T, query: string) => boolean;
  /** Pinned options are listed first, above a divider, while the search is empty. */
  isPinned?: (option: T) => boolean;
  renderValue: (option: T) => ReactNode;
  renderOption: (option: T) => ReactNode;
  placeholder: string;
  searchPlaceholder: string;
  emptyText?: string;
  disabled?: boolean;
  invalid?: boolean;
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
  emptyText = 'No results',
  disabled = false,
  invalid = false,
}: ComboboxProps<T>) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');

  const selected = useMemo(() => (value ? (options.find((option) => getKey(option) === value) ?? null) : null), [options, getKey, value]);

  const needle = query.trim().toLowerCase();
  const filtered = useMemo(() => (needle ? options.filter((option) => matches(option, needle)) : options), [options, matches, needle]);
  const pinned = !needle && isPinned ? filtered.filter(isPinned) : [];
  const rest = pinned.length > 0 && isPinned ? filtered.filter((option) => !isPinned(option)) : filtered;

  const onOpenChange = (next: boolean) => {
    setOpen(next);
    if (next) {
      setQuery('');
    }
  };

  const choose = (option: T) => {
    setOpen(false);
    setQuery('');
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
      <div className="relative w-full">
        <PopoverTrigger asChild>
          <UiButton
            type="button"
            variant="outline"
            role="combobox"
            aria-expanded={open}
            aria-haspopup="listbox"
            aria-invalid={invalid || undefined}
            disabled={disabled}
            className="w-full justify-between px-3 font-normal"
          >
            {selected ? (
              <span className="flex min-w-0 items-center gap-2">{renderValue(selected)}</span>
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
          <CommandInput value={query} onValueChange={setQuery} placeholder={searchPlaceholder} />
          <CommandList className="max-h-64">
            <CommandEmpty>{emptyText}</CommandEmpty>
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
