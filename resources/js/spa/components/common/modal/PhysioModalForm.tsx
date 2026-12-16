import type { FormEvent, ReactNode } from 'react';
import { useReadOnly } from '@/components/common/readOnly';
import { ReadOnlyReason } from '@/components/common/WriteArea';
import { cn } from '@/lib/cn';
import { ModalDraftRestored } from './ModalDraftRestored';

/*
 * The form of a physio modal body (Filament form-modal.css): the body owns the 40px / 0.6rem controls (44px on phones),
 * so the fields inside stay plain kit controls. The date picker trigger is told apart by `aria-required`.
 */
const BODY = [
  '[&_[data-slot=input]]:h-10 [&_[data-slot=native-select]]:h-10 [&_[data-slot=popover-trigger][aria-required]]:h-10',
  '[&_[data-slot=input]]:rounded-[0.6rem] [&_[data-slot=native-select]]:rounded-[0.6rem] [&_[data-slot=textarea]]:rounded-[0.6rem] [&_[data-slot=popover-trigger][aria-required]]:rounded-[0.6rem]',
  'max-md:[&_:is([data-slot=input],[data-slot=native-select],[data-slot=popover-trigger][aria-required])]:min-h-11',
].join(' ');

const TEXTAREA = {
  /** 5.5rem at every width. */
  tall: '[&_[data-slot=textarea]]:min-h-[5.5rem]',
  /** 5.5rem, 4.4rem on phones. */
  short: 'md:[&_[data-slot=textarea]]:min-h-[5.5rem] max-md:[&_[data-slot=textarea]]:min-h-[4.4rem]',
} as const;

export function PhysioModalForm({
  id,
  onSubmit,
  pending = false,
  restoredNote,
  textarea = 'tall',
  children,
}: {
  id: string;
  onSubmit: () => void;
  /** Disables every field while the save runs. */
  pending?: boolean;
  /** The note shown above the fields once a draft was restored. */
  restoredNote?: ReactNode;
  textarea?: keyof typeof TEXTAREA;
  children?: ReactNode;
}) {
  const readOnly = useReadOnly();

  return (
    <form
      id={id}
      noValidate
      className={cn(BODY, TEXTAREA[textarea])}
      onSubmit={(event: FormEvent) => {
        event.preventDefault();
        onSubmit();
      }}
    >
      {restoredNote !== undefined ? <ModalDraftRestored>{restoredNote}</ModalDraftRestored> : null}
      <ReadOnlyReason />
      <fieldset disabled={pending || readOnly} className="m-0 min-w-0 border-0 p-0 pb-6">
        {children}
      </fieldset>
    </form>
  );
}

const GRID = {
  /** Two columns from 640px. */
  two: 'sm:grid-cols-2',
  /** Two columns from 768px. */
  'two-md': 'md:grid-cols-2',
  /** Three columns once the modal is 28rem wide; spans both columns of the grid around it. */
  three: 'sm:col-span-2 sm:@min-[28rem]/modal:grid-cols-3',
} as const;

/** The grid of fields inside a modal section (1.1rem between columns, 0.85rem between rows). */
export function ModalFieldGrid({ layout = 'two', children }: { layout?: keyof typeof GRID; children?: ReactNode }) {
  return <div className={cn('grid min-w-0 grid-cols-1 gap-x-[1.1rem] gap-y-[0.85rem]', GRID[layout])}>{children}</div>;
}

/** One cell of a ModalFieldGrid with a label above its control; `wide` spans both columns from 640px. */
export function ModalFieldCell({ wide = false, children }: { wide?: boolean; children?: ReactNode }) {
  return <div className={cn('flex min-w-0 flex-col gap-1', wide && 'sm:col-span-2')}>{children}</div>;
}

/** The hour, minute and AM/PM row of a time field. */
export function ModalTimeRow({ children }: { children?: ReactNode }) {
  return (
    <div className="grid grid-cols-[3.25rem_auto_3.25rem_minmax(0,1fr)] items-center gap-[0.35rem] [&_[data-slot=input]]:px-2 [&_[data-slot=input]]:text-center">
      {children}
    </div>
  );
}

/** The colon between hour and minute. */
export function ModalTimeSeparator() {
  return (
    <span aria-hidden="true" className="text-center font-semibold text-muted-foreground">
      {':'}
    </span>
  );
}

/** A line of small print under a control (form-modal.css hint: 12px, the section label gray). */
export function ModalHint({ children }: { children?: ReactNode }) {
  return <p className="mt-1.5 text-xs text-faint-foreground">{children}</p>;
}

/** The patient the modal is for: initials disc, name and file number on a band. */
export function ModalPatientCard({ initials, name, fileNo }: { initials?: ReactNode; name?: ReactNode; fileNo?: ReactNode }) {
  return (
    <div className="flex items-center gap-[0.65rem] rounded-[0.6rem] border border-border bg-band px-3 py-[0.55rem]">
      <div aria-hidden="true" className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/16 text-[0.68rem] font-bold text-primary">
        {initials}
      </div>
      <div className="min-w-0">
        <div className="text-sm font-semibold text-modal-title [overflow-wrap:anywhere]">{name}</div>
        {fileNo ? <div className="mt-[0.1rem] text-[0.72rem] text-faint-foreground">{fileNo}</div> : null}
      </div>
    </div>
  );
}
