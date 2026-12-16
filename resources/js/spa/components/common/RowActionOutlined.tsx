import { useWriteLock } from '@/components/common/readOnly';
import { cn } from '@/lib/cn';
import { PanelLink } from '@/lib/navigation/PanelLink';
import type { RowAction } from './rowActionTypes';

const OUTLINED =
  'inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-sm border bg-background no-underline outline-none transition-[background-color,border-color,color] duration-150 ease-[ease] focus-visible:shadow-focus disabled:pointer-events-none disabled:opacity-50 max-lg:size-11 [&_svg]:size-[0.9375rem]';

/** `danger` is the record pages' red trash square (Filament .pcd-icon-btn--danger); other tones as before. */
const OUTLINED_TONE = {
  default: 'border-border text-control-foreground hover:border-control-border hover:bg-band hover:text-foreground',
  view: 'border-primary-border text-primary hover:border-primary-border-strong hover:bg-primary-tint hover:text-primary-ink dark:hover:text-primary',
  danger: 'border-destructive/30 text-destructive hover:border-destructive/45 hover:bg-destructive/5',
} as const;


/** One record-page outlined square: a panel link with `to`, else a button. Its name is "<action>: <row>". */
export function OutlinedAction({ action, row, separator, large }: { action: RowAction; row: string; separator: string; large: boolean }) {
  const name = `${action.label}${separator}${row}`;
  const lock = useWriteLock(action.writes === true, action.disabled, action.title);
  const className = cn(OUTLINED, large && 'max-lg:size-12', OUTLINED_TONE[action.tone ?? 'default']);

  if (action.to !== undefined) {
    return (
      <PanelLink to={action.to} aria-label={name} title={action.title} data-slot="row-action" className={className}>
        {action.icon}
      </PanelLink>
    );
  }

  return (
    <button type="button" aria-label={name} data-slot="row-action" {...lock} onClick={action.onSelect} className={className}>
      {action.icon}
    </button>
  );
}
