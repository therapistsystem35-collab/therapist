import { MagnifyingGlassIcon } from '@heroicons/react/24/outline';

/** Search field. Props: value, placeholder, onChange. */
export function SearchInput({ value, placeholder, onChange }: { value: string; placeholder: string; onChange: (value: string) => void }) {
  return (
    <label className="relative block">
      <span className="sr-only">{placeholder}</span>
      <MagnifyingGlassIcon className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted" aria-hidden="true" />
      <input
        type="search"
        value={value}
        placeholder={placeholder}
        onChange={(event) => onChange(event.target.value)}
        className="h-control w-full rounded-control border border-[var(--tl-control-border-color)] bg-surface ps-9 pe-3 text-control outline-none placeholder:text-muted focus:border-primary focus:shadow-focus"
      />
    </label>
  );
}
