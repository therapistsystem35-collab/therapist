import type { ReactNode } from 'react';

/*
 * The text blocks of the session template modals (Filament assigned-templates.css .at-assign-intro, .at-modal-lead,
 * .at-modal-copy, .at-modal-hint): a boxed lead with a line of copy, and the small note under a field.
 */

/** The box above the template field: a 14px semibold lead and a 13px gray line. */
export function ModalIntro({ lead, children }: { lead: ReactNode; children?: ReactNode }) {
  return (
    <div className="mb-5 rounded-[0.625rem] border border-border bg-subtle px-4 py-3.5">
      <p className="m-0 text-sm leading-[1.55] font-semibold text-foreground">{lead}</p>
      <p className="m-0 mt-1.5 text-[0.8125rem] leading-[1.55] text-muted-foreground">{children}</p>
    </div>
  );
}

/** The note under a field, on a box (.at-modal-hint). */
export function ModalNote({ children }: { children?: ReactNode }) {
  return <p className="m-0 mt-2.5 rounded-[0.625rem] border border-border bg-subtle px-3 py-2 text-xs leading-[1.45] text-control-foreground">{children}</p>;
}

/** A lead and a line of copy without the box (the remove template modal body). */
export function ModalLead({ lead, children }: { lead: ReactNode; children?: ReactNode }) {
  return (
    <div className="px-6 pt-5 pb-6">
      <p className="m-0 text-sm leading-[1.55] font-semibold text-foreground">{lead}</p>
      <p className="m-0 mt-2 text-[0.8125rem] leading-[1.55] text-muted-foreground">{children}</p>
    </div>
  );
}
