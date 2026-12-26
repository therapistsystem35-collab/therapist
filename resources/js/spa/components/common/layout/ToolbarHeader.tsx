import type { ReactNode } from 'react';

/*
 * A page header with a small caps eyebrow, the h1 and a line under it, one centered tool and actions on the end side
 * (Filament .pac-header on the physio appointment chain page).
 *
 * From lg: three columns (titles | tool centered | actions). Below lg: the titles take their own row, then the tool
 * on the start side and the actions on the end side. Below 640px the tool stretches to the free width, and below
 * 361px it takes its own row above the actions.
 */
export function ToolbarHeader({
  eyebrow,
  title,
  subtitle,
  tool,
  actions,
}: {
  eyebrow?: ReactNode;
  title: ReactNode;
  /** The line under the title (AppointmentCounts). */
  subtitle?: ReactNode;
  /** The centered control (a FilterPillGroup). */
  tool?: ReactNode;
  actions?: ReactNode;
}) {
  return (
    <header className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-x-4 gap-y-3 max-lg:grid-cols-[minmax(0,1fr)_auto] max-lg:gap-3">
      <div className="col-start-1 row-start-1 min-w-0 justify-self-start max-lg:col-span-2">
        {eyebrow !== undefined ? (
          <p className="m-0 text-[0.6875rem] font-bold tracking-[0.08em] text-muted-foreground uppercase">{eyebrow}</p>
        ) : null}
        <h1 className="m-0 mt-[0.2rem] text-[1.35rem] leading-[1.2] font-bold tracking-[-0.02em] text-foreground max-sm:text-xl">{title}</h1>
        {subtitle}
      </div>
      {tool !== undefined ? (
        <div className="relative z-20 col-start-2 row-start-1 flex min-w-0 flex-col items-center justify-self-center max-lg:col-start-1 max-lg:row-start-2 max-lg:items-start max-lg:justify-self-start max-sm:w-full max-sm:justify-self-stretch max-[361px]:col-span-2">
          {tool}
        </div>
      ) : null}
      {actions !== undefined ? (
        <div className="col-start-3 row-start-1 flex flex-wrap items-center justify-end gap-2 justify-self-end max-lg:col-start-2 max-lg:row-start-2 max-lg:w-full max-[361px]:col-span-2 max-[361px]:col-start-1 max-[361px]:row-start-3">
          {actions}
        </div>
      ) : null}
    </header>
  );
}
