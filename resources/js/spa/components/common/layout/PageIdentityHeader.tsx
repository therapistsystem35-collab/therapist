import type { ReactNode } from 'react';

/**
 * The top of a physio record page (Filament .pp-header): an initials circle and the record's name as the page h1,
 * optional badges beside the name, and actions on the end side (Button size="record": `tinted` for Schedule, an
 * `outlined` icon-only button for the ⋯ menu).
 *
 * Below md the actions drop under the name; below lg the header sticks to the top of the page body, the name grows
 * to 20px and the actions take the full width, as the Filament record pages' phone and tablet layout does.
 */
export function PageIdentityHeader({
  initials,
  name,
  badges,
  actions,
}: {
  /** One or two letters for the circle; decorative (the name is the heading). */
  initials: string;
  name: ReactNode;
  badges?: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <header className="flex flex-wrap items-center justify-between gap-4 max-lg:sticky max-lg:top-0 max-lg:z-[21] max-lg:gap-3 max-lg:bg-background max-lg:py-2 max-md:flex-col max-md:items-stretch">
      <div className="flex min-w-0 items-center gap-3.5 max-sm:flex-wrap">
        <span
          aria-hidden="true"
          className="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary-soft text-sm font-bold tracking-[0.02em] text-primary dark:text-primary-ink"
        >
          {initials}
        </span>
        <h1 className="m-0 text-base leading-[1.35] font-semibold tracking-[-0.02em] text-foreground max-lg:text-xl max-lg:wrap-anywhere">{name}</h1>
        {badges}
      </div>
      {actions !== undefined ? <div className="flex flex-wrap items-center gap-2 max-lg:w-full">{actions}</div> : null}
    </header>
  );
}
