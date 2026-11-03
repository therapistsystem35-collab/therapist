import type { ReactNode } from 'react';

/** A full-width bordered row that is one button (pick a session, open the pain map). */
export function RowButton({
  leading,
  title,
  meta,
  selected = false,
  onClick,
}: {
  leading?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  selected?: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={selected ? 'true' : undefined}
      className={`flex w-full items-center gap-3 rounded-control border px-3 py-2 text-start text-control focus-visible:shadow-focus ${selected ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-surface text-foreground hover:bg-[color-mix(in_srgb,var(--muted-foreground)_12%,var(--background))]'}`}
    >
      {leading}
      <span className="flex min-w-0 flex-col items-start gap-1">
        <span className="font-medium">{title}</span>
        {meta !== undefined && meta !== null && meta !== '' ? <span className={`text-label ${selected ? 'text-primary-foreground/80' : 'text-muted-foreground'}`}>{meta}</span> : null}
      </span>
    </button>
  );
}
