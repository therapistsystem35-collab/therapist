import { useId, type ReactNode } from 'react';
import { ChevronDownIcon } from './icons';
import { useCollapsiblePersist } from './useCollapsiblePersist';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

/*
 * A record page section card (the physio patient profile's "Patient information" and cases cards), with the
 * Filament page's exact chrome:
 *
 * - `eyebrow` mode: a small caps label, a subtitle (`collapsedSubtitle` while closed), an optional `badge`, and,
 *   when `collapsible`, the whole header row is the toggle with a chevron at the end.
 * - `toolbar` mode (`toolbarStart` / `toolbarEnd`): no label; a search on the start side, buttons on the end side,
 *   then the chevron. The card has no padding and the body sits flush (a table).
 *
 * Open state is controlled (`open` + `onOpenChange`) or uncontrolled (`defaultOpen`, remembered in localStorage under
 * `persistKey` as 'true' / 'false'). A closed body stays mounted but is `inert` (out of the tab order and the
 * accessibility tree) and folds to zero height.
 */
export interface SectionCardProps {
  /** Small caps label above the subtitle (an h2). Leave out in toolbar mode. */
  eyebrow?: ReactNode;
  subtitle?: ReactNode;
  /** The subtitle while the body is closed ("Show details"). Defaults to `subtitle`. */
  collapsedSubtitle?: ReactNode;
  /** A status beside the chevron (a Badge). */
  badge?: ReactNode;
  /** Toolbar mode: the start side (a SearchInput). */
  toolbarStart?: ReactNode;
  /** Toolbar mode: the end side (buttons), before the chevron. */
  toolbarEnd?: ReactNode;
  /** Adds the chevron that folds the body. */
  collapsible?: boolean;
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
  /** Uncontrolled start state. Default open. */
  defaultOpen?: boolean;
  /** localStorage key that remembers the uncontrolled state ('true' / 'false'). */
  persistKey?: string;
  /** The toggle's accessible name ("Patient information, Active patient", "Toggle cases list"). */
  toggleLabel?: string;
  /** The body's accessible name in toolbar mode ("Cases list"); it becomes a named region. */
  bodyLabel?: string;
  /** An id for the card, as a jump target (`#section-cases`). */
  anchorId?: string;
  children?: ReactNode;
}

/** The rotating chevron. `well` gives it the tile fill of the eyebrow header; the toolbar one is bare. */
function Chevron({ open, well }: { open: boolean; well: boolean }) {
  return (
    <span
      aria-hidden="true"
      className={cn(
        'relative inline-flex size-7 shrink-0 items-center justify-center rounded-sm transition-[transform,background-color,color] duration-[250ms,150ms,150ms] ease-[ease] motion-reduce:transition-none',
        'before:absolute before:-inset-2 before:content-[""]',
        well &&
          'bg-tile text-muted-foreground group-hover/toggle:bg-primary-soft group-hover/toggle:text-foreground dark:group-hover/toggle:bg-tile dark:group-hover/toggle:text-muted-foreground',
        open && 'rotate-180',
      )}
    >
      <ChevronDownIcon className="size-[13px]" />
    </span>
  );
}

export function SectionCard({
  eyebrow,
  subtitle,
  collapsedSubtitle,
  badge,
  toolbarStart,
  toolbarEnd,
  collapsible = false,
  open: controlledOpen,
  onOpenChange,
  defaultOpen = true,
  persistKey,
  toggleLabel,
  bodyLabel,
  anchorId,
  children,
}: SectionCardProps) {
  const { t } = useT();
  const [storedOpen, setStoredOpen] = useCollapsiblePersist({ defaultOpen, persistKey: controlledOpen === undefined ? persistKey : null });
  const open = !collapsible || (controlledOpen ?? storedOpen);
  const baseId = useId();
  const headingId = `${baseId}-heading`;
  const bodyId = `${baseId}-body`;
  const toolbar = toolbarStart !== undefined || toolbarEnd !== undefined;

  const toggle = () => {
    const next = !open;
    if (controlledOpen === undefined) {
      setStoredOpen(next);
    }
    onOpenChange?.(next);
  };

  const shownSubtitle = !open && collapsedSubtitle !== undefined ? collapsedSubtitle : subtitle;
  const titles = (
    <span className="block min-w-0">
      {eyebrow !== undefined ? (
        <span className="block text-[11px] leading-[1.3] font-bold tracking-[0.08em] text-foreground uppercase">{eyebrow}</span>
      ) : null}
      {eyebrow !== undefined && shownSubtitle !== undefined ? ' ' : null}
      {shownSubtitle !== undefined ? <span className="mt-[3px] block text-xs leading-[1.45] text-muted-foreground">{shownSubtitle}</span> : null}
    </span>
  );
  const meta =
    badge !== undefined || collapsible ? (
      <span className="flex shrink-0 items-center gap-2">
        {badge}
        {collapsible ? <Chevron open={open} well /> : null}
      </span>
    ) : null;

  const body = (
    <div
      id={bodyId}
      role={toolbar && bodyLabel !== undefined ? 'region' : undefined}
      aria-label={toolbar ? bodyLabel : undefined}
      inert={!open}
      data-state={open ? 'open' : 'closed'}
      className={cn(
        'grid transition-[grid-template-rows] duration-[280ms] ease-[ease] motion-reduce:transition-none',
        open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]',
        open && !toolbar && 'mt-3.5',
      )}
    >
      <div className="min-h-0 overflow-hidden">{children}</div>
    </div>
  );

  if (toolbar) {
    return (
      <section id={anchorId} className="overflow-hidden rounded-lg border bg-card text-card-foreground">
        <div
          className={cn(
            'flex items-center justify-between gap-4 bg-card px-6 py-4 max-sm:flex-col max-sm:items-stretch max-sm:p-4',
            open && 'border-b border-muted dark:border-border',
          )}
        >
          {toolbarStart !== undefined ? <div className="relative max-w-[420px] flex-auto max-sm:max-w-none">{toolbarStart}</div> : null}
          <div className="ms-auto flex shrink-0 items-center gap-2 max-sm:ms-0 max-sm:w-full max-sm:justify-end">
            {toolbarEnd}
            {collapsible ? (
              <button
                type="button"
                aria-expanded={open}
                aria-controls={bodyId}
                aria-label={toggleLabel ?? t('kit.section_card.toggle')}
                onClick={toggle}
                className="relative inline-flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-sm text-muted-foreground outline-none hover:bg-tile-hover hover:text-foreground focus-visible:shadow-focus dark:bg-tile dark:hover:bg-tile dark:hover:text-muted-foreground"
              >
                <Chevron open={open} well={false} />
              </button>
            ) : null}
          </div>
        </div>
        {body}
      </section>
    );
  }

  return (
    <section id={anchorId} aria-labelledby={headingId} className="rounded-lg border bg-card px-6 py-4 text-card-foreground">
      <div className="flex flex-col gap-3">
        {collapsible ? (
          <h2 id={headingId} className="m-0">
            <button
              type="button"
              aria-expanded={open}
              aria-controls={bodyId}
              aria-label={toggleLabel}
              onClick={toggle}
              className="group/toggle m-0 flex w-full cursor-pointer items-start justify-between gap-3 rounded-sm border-0 bg-transparent p-0 text-start outline-none focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-primary"
            >
              {titles}{' '}
              {meta}
            </button>
          </h2>
        ) : (
          <div className="flex items-start justify-between gap-3">
            <h2 id={headingId} className="m-0 min-w-0">
              {titles}
            </h2>
            {meta}
          </div>
        )}
      </div>
      {body}
    </section>
  );
}
