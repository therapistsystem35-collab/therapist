import { MagnifyingGlassIcon } from './icons';
import type { KeyboardEvent } from 'react';

/** Search field. Props: value, placeholder, onChange, onSubmit. */
export function SearchInput({
  value,
  placeholder,
  onChange,
  onSubmit,
}: {
  value: string;
  placeholder: string;
  onChange: (value: string) => void;
  onSubmit?: () => void;
}) {
  function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key !== 'Enter' || onSubmit === undefined) {
      return;
    }
    event.preventDefault();
    onSubmit();
  }

  return (
    <label className="relative block">
      <span className="sr-only">{placeholder}</span>
      <MagnifyingGlassIcon className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
      <input
        type="search"
        value={value}
        placeholder={placeholder}
        onChange={(event) => onChange(event.target.value)}
        onKeyDown={onKeyDown}
        className="h-control w-full rounded-control border border-border bg-surface ps-9 pe-3 text-control outline-none placeholder:text-muted-foreground focus:border-primary focus:shadow-focus"
      />
    </label>
  );
}
