import { SearchIcon } from './icons';
import type { KeyboardEvent } from 'react';
import { cn } from '@/lib/cn';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';

/**
 * `variant="record"`: the record pages' case search (Filament .cl-search): taller (10px / 12px padding), 12px radius,
 * 14px text, a faint 16px magnifier 12px from the start edge, and an accent border with a soft 4px ring on focus.
 * Default `default` (unchanged).
 */
const RECORD = {
  group:
    'h-auto rounded-xl bg-background shadow-none transition-[border-color,box-shadow] duration-180 ease-[ease] has-[[data-slot=input-group-control]:focus-visible]:border-primary/50 has-[[data-slot=input-group-control]:focus-visible]:ring-4 has-[[data-slot=input-group-control]:focus-visible]:ring-primary/12',
  addon: 'ps-3 text-faint-foreground [&>svg]:size-4',
  input: 'h-auto py-2.5 pe-3 text-sm text-foreground md:text-sm',
} as const;

/** Search field. Props: value, placeholder, onChange, onSubmit, variant. */
export function SearchInput({
  value,
  placeholder,
  onChange,
  onSubmit,
  variant = 'default',
  touch = false,
  label,
}: {
  value: string;
  placeholder: string;
  onChange: (value: string) => void;
  onSubmit?: () => void;
  variant?: 'default' | 'record';
  /** 44px tall below lg (the default is unchanged). */
  touch?: boolean;
  /** The accessible name when it differs from the placeholder (a placeholder ending in an ellipsis). */
  label?: string;
}) {
  const record = variant === 'record';

  function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key !== 'Enter' || onSubmit === undefined) {
      return;
    }
    event.preventDefault();
    onSubmit();
  }

  return (
    <InputGroup className={cn(record && RECORD.group, touch && 'max-lg:h-11') || undefined} data-variant={record ? 'record' : undefined}>
      <InputGroupAddon className={record ? RECORD.addon : undefined}>
        <SearchIcon aria-hidden="true" />
      </InputGroupAddon>
      <InputGroupInput
        type="search"
        value={value}
        placeholder={placeholder}
        aria-label={label ?? placeholder}
        autoComplete={record ? 'off' : undefined}
        className={cn(record && RECORD.input, touch && 'max-lg:h-full') || undefined}
        onChange={(event) => onChange(event.target.value)}
        onKeyDown={onKeyDown}
      />
    </InputGroup>
  );
}
