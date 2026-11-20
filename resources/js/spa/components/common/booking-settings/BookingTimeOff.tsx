import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { CalendarDaysIcon, ChevronDownIcon, Icon, Trash2Icon } from '@/components/common/icons';
import { Collapsible } from '@/components/common/Collapsible';
import { CollapsibleTrigger } from '@/components/ui/collapsible';

/** The list of time off. */
export function BookingTimeOffList({ label, children }: { label: string; children?: ReactNode }) {
  return (
    <ul aria-label={label} className="flex flex-col">
      {children}
    </ul>
  );
}

/** One time off: calendar icon, when, the note, and a trash button. */
export function BookingTimeOffRow({ when, note, removeLabel, disabled = false, onRemove }: { when: string; note?: string; removeLabel: string; disabled?: boolean; onRemove: () => void }) {
  return (
    <li className="flex items-start gap-3 border-t border-border py-2.5 first:border-t-0">
      <span className="mt-0.5 text-muted-foreground">
        <Icon icon={CalendarDaysIcon} size="md" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col gap-0.5">
        <span className="text-sm font-medium text-foreground">{when}</span>
        {note ? <span className="text-small text-muted-foreground [overflow-wrap:anywhere]">{note}</span> : null}
      </div>
      <Button variant="danger" iconOnly touch disabled={disabled} icon={<Icon icon={Trash2Icon} />} title={removeLabel} onClick={onRemove}>
        {removeLabel}
      </Button>
    </li>
  );
}

/** A card that opens and closes ("More options"): the title and a one-line hint are the button. Closed to start with. */
export function BookingDisclosure({ title, hint, children }: { title: string; hint: string; children?: ReactNode }) {
  return (
    <section className="rounded-2xl border border-border bg-card shadow-xs">
      <Collapsible>
        <CollapsibleTrigger className="group flex w-full cursor-pointer items-center justify-between gap-3 rounded-2xl px-6 py-4 text-start focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary">
          <span className="flex min-w-0 flex-col gap-0.5">
            <span className="text-body-lg font-[650] tracking-[-0.01em] text-foreground">{title}</span>
            <span className="text-small leading-[1.45] text-muted-foreground">{hint}</span>
          </span>
          <span className="shrink-0 text-muted-foreground transition-transform motion-reduce:transition-none group-data-[state=open]:rotate-180">
            <Icon icon={ChevronDownIcon} size="md" />
          </span>
        </CollapsibleTrigger>
        <Collapsible.Content>
          <div className="flex flex-col gap-4 px-6 pb-5">{children}</div>
        </Collapsible.Content>
      </Collapsible>
    </section>
  );
}
