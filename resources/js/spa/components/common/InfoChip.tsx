import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';

/**
 * A shortcut tile beside the information boxes (Filament .pp-info-chip): a small caps key over a value, with an
 * optional muted suffix ("2 active / 3"). It is a button with `onClick`, a panel link with `to`, or static text.
 */
export interface InfoChipProps {
  /** The small caps key ("Cases", "Next visit"). */
  label: ReactNode;
  value: ReactNode;
  /** Muted text after the value ("/ 3"). */
  suffix?: ReactNode;
  onClick?: () => void;
  /** A panel path; wins over `onClick`. */
  to?: string;
  /** A tooltip. */
  title?: string;
}

const SHAPE =
  'flex h-full min-h-full w-full min-w-0 flex-col justify-center gap-0.5 rounded-[10px] border bg-tile px-3 py-2 text-start';
const ACTION =
  'cursor-pointer bg-clip-padding text-inherit no-underline outline-none transition-[border-color,background-color] duration-150 ease-[ease] hover:border-primary/38 hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary dark:hover:border-primary-border dark:hover:bg-tile';

function Content({ label, value, suffix }: Pick<InfoChipProps, 'label' | 'value' | 'suffix'>) {
  return (
    <>
      <span className="text-[10px] leading-[1.3] font-bold tracking-[0.06em] text-muted-foreground uppercase">{label}</span>{' '}
      <span className="text-[13px] leading-[1.3] font-semibold text-foreground">
        {value}
        {suffix !== undefined ? <span className="font-medium text-muted-foreground"> {suffix}</span> : null}
      </span>
    </>
  );
}

export function InfoChip({ label, value, suffix, onClick, to, title }: InfoChipProps) {
  const content = <Content label={label} value={value} suffix={suffix} />;

  if (to !== undefined) {
    return (
      <PanelLink to={to} title={title} data-slot="info-chip" className={cn(SHAPE, ACTION)}>
        {content}
      </PanelLink>
    );
  }

  if (onClick !== undefined) {
    return (
      <button type="button" title={title} data-slot="info-chip" onClick={onClick} className={cn(SHAPE, ACTION)}>
        {content}
      </button>
    );
  }

  return (
    <span data-slot="info-chip" title={title} className={SHAPE}>
      {content}
    </span>
  );
}
