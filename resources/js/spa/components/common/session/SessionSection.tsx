import { useState, type ReactNode } from 'react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { cn } from '@/lib/cn';
import { ChevronDownIcon } from '../icons';

/*
 * The session panel of the physio case page (Filament case-session-panel.blade.php; Physio/Patient/patientSessionDetail.css
 * .pcd-session-panel): a column of collapsible section cards, each with a 3px accent on the start side and a tinted head
 * whose title takes the accent color. The head fades to the card color while the section is open.
 */

/** The head tints and their open outlines (patientSessionDetail.css .psd-*-card): Info and Exercises tint, Treatment and Templates soft. */
const HEAD = {
  info: { closed: 'bg-session-head-info', open: 'bg-linear-to-b from-session-head-info to-card border-session-line-info' },
  treatment: { closed: 'bg-primary-soft', open: 'bg-linear-to-b from-primary-soft to-card border-session-line-treatment' },
  exercises: { closed: 'bg-primary-tint', open: 'bg-linear-to-b from-primary-tint to-card border-session-line-exercises' },
  templates: { closed: 'bg-primary-soft', open: 'bg-linear-to-b from-primary-soft to-card border-session-line-treatment' },
} as const;

export type SessionSectionTone = keyof typeof HEAD;

/** The panel's column, positioned so its loading overlay covers it (.pcd-session-panel-body). */
export function SessionPanelFrame({ loading = false, loadingLabel, children }: { loading?: boolean; loadingLabel?: ReactNode; children?: ReactNode }) {
  return (
    <div className="relative flex min-h-40 flex-col gap-[0.85rem]">
      <SectionOverlay show={loading} variant="spinner" message={loadingLabel} />
      {children}
    </div>
  );
}

/** The toolbar over the sections (.pcd-session-panel__toolbar): end-aligned buttons, stacked and full width on phones. */
export function SessionToolbar({ children }: { children?: ReactNode }) {
  return <div className="flex justify-end gap-2 max-md:flex-col max-md:[&>*]:w-full">{children}</div>;
}

export function SessionSection({
  tone,
  title,
  subtitle,
  collapsedSubtitle,
  toggleLabel,
  actions,
  padded = true,
  defaultOpen = true,
  id,
  children,
}: {
  tone: SessionSectionTone;
  title: ReactNode;
  subtitle?: ReactNode;
  /** The subtitle while the section is closed ("Tap to expand"). */
  collapsedSubtitle?: ReactNode;
  /** The chevron's accessible name ("Toggle Treatment"). */
  toggleLabel: string;
  actions?: ReactNode;
  /** False for a section whose body is a table that runs edge to edge. */
  padded?: boolean;
  defaultOpen?: boolean;
  id?: string;
  children?: ReactNode;
}) {
  const [open, setOpen] = useState(defaultOpen);
  const shownSubtitle = !open && collapsedSubtitle !== undefined ? collapsedSubtitle : subtitle;
  const hasSubtitle = shownSubtitle !== undefined && shownSubtitle !== null && shownSubtitle !== '';

  return (
    <Collapsible
      id={id}
      open={open}
      onOpenChange={setOpen}
      data-slot="session-section"
      data-tone={tone}
      className="overflow-hidden rounded-lg border border-s-[3px] border-border border-s-primary bg-card shadow-card"
    >
      <div className={cn('flex flex-wrap items-center gap-3 border-b px-4 py-3 transition-colors', open ? HEAD[tone].open : cn(HEAD[tone].closed, 'border-transparent'))}>
        <CollapsibleTrigger className="flex min-h-10 min-w-0 flex-1 items-center text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
          <span className="flex min-w-0 flex-col gap-0.5">
            <span className="text-[15px] font-semibold tracking-[0.04em] text-primary uppercase">{title}</span>
            {hasSubtitle ? <span className="text-xs leading-[1.35] font-medium text-section-subtitle">{shownSubtitle}</span> : null}
          </span>
        </CollapsibleTrigger>
        {actions !== undefined && actions !== null ? <div className="flex shrink-0 flex-wrap items-center justify-end gap-2 max-md:order-last max-md:w-full max-md:[&>*]:flex-1">{actions}</div> : null}
        <CollapsibleTrigger
          aria-label={toggleLabel}
          className={cn(
            'inline-flex size-[30px] shrink-0 items-center justify-center rounded-[9px] border border-control-quiet-border bg-background text-control-quiet-foreground shadow-chevron transition-[transform,background,border-color,color] duration-[280ms] hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
            open && 'rotate-180 border-control-quiet-open-border bg-control-quiet-open text-primary',
          )}
        >
          <ChevronDownIcon aria-hidden="true" className="size-4" />
        </CollapsibleTrigger>
      </div>
      <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
        <div className={cn(padded && 'px-4 pt-3.5 pb-4')}>{children}</div>
      </CollapsibleContent>
    </Collapsible>
  );
}
