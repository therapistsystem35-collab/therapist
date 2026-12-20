import type { ReactNode } from 'react';
import { Button } from './Button';
import { LockIcon } from './icons';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';

/*
 * The physio patient record's always-editable form card (Filament Subjective Info: .pp-card.si-overview-card /
 * .si-clinical-card, public/css/filament/Physio/Patient/patientSubjectiveInfo.css and patientDetails.css on
 * origin/main). One card holds the whole tab: a small caps header, the field grid, divided subsections and a
 * sticky save bar inside the card.
 */

/**
 * The card (.pp-card: 1px border, 12px radius, 20px 24px padding) with its header row (.pp-card-head: wraps,
 * 12px gap, 18px below): a small caps `eyebrow` (an h2) over a `subtitle`, and an `aside` on the end side.
 * No overflow clipping, so a RecordSaveBar inside stays sticky to the viewport.
 */
export function RecordFormCard({ eyebrow, subtitle, aside, children }: { eyebrow: ReactNode; subtitle?: ReactNode; aside?: ReactNode; children?: ReactNode }) {
  return (
    <section className="rounded-lg border bg-card px-6 py-5 text-card-foreground">
      <div className="mb-[18px] flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h2 className="m-0 text-[11px] leading-[1.3] font-bold tracking-[0.08em] text-foreground uppercase">{eyebrow}</h2>
          {subtitle !== undefined && subtitle !== null ? <div className="mt-[3px] text-xs leading-[1.45] text-muted-foreground">{subtitle}</div> : null}
        </div>
        {aside !== undefined && aside !== null ? <div className="min-w-0">{aside}</div> : null}
      </div>
      {children}
    </section>
  );
}

/** The header's lock line (.si-identity-notice, role=status): a red lock, then the text, in an `output`. */
export function LockNotice({ children }: { children: ReactNode }) {
  return (
    <output className="inline-flex items-center gap-[0.35rem]">
      <LockIcon aria-hidden="true" className="size-[11px] shrink-0 text-destructive" />
      <span>{children}</span>
    </output>
  );
}

/** Statuses stacked on the header's end side (.pp-portal-head-badges: a column, end-aligned, 6px apart). */
export function RecordHeadBadges({ children }: { children?: ReactNode }) {
  return <div className="flex flex-col items-end gap-1.5">{children}</div>;
}

/**
 * The field grid (.si-overview-grid): three columns with a 16px / 20px gap, two from 1024px down (16px gap),
 * one from 640px down (14px gap).
 */
export function RecordFormGrid({ children }: { children?: ReactNode }) {
  return (
    <div className="grid grid-cols-1 items-start gap-3.5 *:min-w-0 min-[641px]:grid-cols-2 min-[641px]:gap-4 min-[1025px]:grid-cols-3 min-[1025px]:gap-x-5">
      {children}
    </div>
  );
}

/** A grid cell across every column (.si-overview-grid__full: the address, the clinical note). */
export function RecordFormFull({ children }: { children?: ReactNode }) {
  return <div className="col-span-full min-w-0">{children}</div>;
}

/**
 * A field label in the record style (.pp-inp-label: 11px, medium, muted, upper case, .05em tracking), with an
 * optional inline hint after it (.si-field-hint-inline: 10px, normal case, faint). Pass it as a Field `label`.
 */
export function RecordFieldLabel({ children, hint }: { children: ReactNode; hint?: ReactNode }) {
  return (
    <span className="text-[11px] leading-normal font-medium tracking-[0.05em] text-muted-foreground uppercase">
      {children}
      {hint !== undefined && hint !== null && hint !== '' ? (
        <>
          {' '}
          <span className="text-[10px] font-normal tracking-normal text-faint-foreground normal-case">{hint}</span>
        </>
      ) : null}
    </span>
  );
}

/**
 * A subsection of the card (.si-overview-emergency / .si-clinical-block): a 13px semibold title (not upper case)
 * and a muted line, 14px above its fields. `divider` (default) draws the 1px rule 18px above, 20px below the
 * previous block; the first block of a card leaves it out.
 */
export function RecordFormSection({ title, description, divider = true, children }: { title: ReactNode; description?: ReactNode; divider?: boolean; children?: ReactNode }) {
  return (
    <div className={cn(divider && 'mt-5 border-t pt-[18px]')}>
      <div className="mb-3.5">
        <h3 className="m-0 text-[13px] font-semibold text-control-foreground">{title}</h3>
        {description !== undefined && description !== null ? <p className="m-0 mt-1 text-xs leading-[1.4] text-muted-foreground">{description}</p> : null}
      </div>
      {children}
    </div>
  );
}

/**
 * The card's save row (.si-overview-form__actions): a bordered, rounded bar pinned 12px above the bottom of the
 * screen while the card is in view, with the state on the start side and Discard / Save on the end side. With
 * unsaved edits the bar takes an accent border and the note turns accent and semibold. From 640px down it is
 * no longer pinned and the note takes its own row. Save submits the form `formId` and is off until `dirty`.
 */
export function RecordSaveBar({
  formId,
  dirty,
  busy = false,
  note,
  saveLabel,
  busyLabel,
  discardLabel,
  onDiscard,
}: {
  formId: string;
  dirty: boolean;
  busy?: boolean;
  /** "No unsaved changes" / "Unsaved changes". */
  note: ReactNode;
  saveLabel: ReactNode;
  busyLabel?: ReactNode;
  discardLabel?: ReactNode;
  /** Shows Discard (pass it only while there is something to discard). */
  onDiscard?: () => void;
}) {
  const { t } = useT();

  return (
    <section
      aria-label={t('kit.sticky_save_bar.label')}
      data-dirty={dirty ? '' : undefined}
      className={cn(
        'sticky bottom-3 z-[5] mt-5 flex items-center justify-end gap-2.5 rounded-lg border bg-card/92 px-4 py-3.5 shadow-xs backdrop-blur-[8px] transition-[border-color,box-shadow] duration-150 ease-[ease] motion-reduce:transition-none max-sm:static max-sm:flex-wrap',
        dirty && 'border-primary/28 shadow-md shadow-primary/12',
      )}
    >
      <p className={cn('m-0 me-auto text-xs max-sm:basis-full', dirty ? 'font-semibold text-primary-ink' : 'text-muted-foreground')}>{note}</p>
      {onDiscard !== undefined ? (
        <Button variant="secondary" disabled={busy} onClick={onDiscard}>
          {discardLabel ?? t('kit.cancel')}
        </Button>
      ) : null}
      <Button writes variant="primary" type="submit" form={formId} busy={busy} busyLabel={busyLabel} disabled={!dirty}>
        {saveLabel}
      </Button>
    </section>
  );
}
