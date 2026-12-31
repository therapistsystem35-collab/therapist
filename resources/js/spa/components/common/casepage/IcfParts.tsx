import type { ReactNode } from 'react';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Text } from '@/components/common/Text';
import { cn } from '@/lib/cn';

/*
 * Presentational parts of the case ICF tab (pages/physio/patients/case/icf): the canvas frame the chart's nodes sit
 * in, a box's node card, the "contextual factors" label node, a qualifier badge, and the rows of a box's editor and
 * prefill list. They take text and values only; the page owns the chart and the canvas (React Flow).
 */

/** A qualifier as a soft badge (`+3`, `−2`, `4`), its meaning for screen readers and on hover. */
export function IcfQualifierBadge({ value, tone, label }: { value: string; tone: BadgeTone; label: string }) {
  return (
    <span title={label} className="inline-flex shrink-0">
      <Badge tone={tone}>
        <span aria-hidden="true" className="tabular-nums">{value}</span>
        <span className="sr-only">{label}</span>
      </Badge>
    </span>
  );
}

/**
 * The area the chart's canvas fills: a bordered, dotted-background box of fixed height (taller from 768px), its
 * toolbar laid over the top end corner. `label` names the region for screen readers.
 */
export function IcfCanvasFrame({ label, toolbar, children }: { label: string; toolbar?: ReactNode; children: ReactNode }) {
  return (
    <section aria-label={label} className="relative h-[520px] overflow-hidden rounded-lg border border-border bg-muted/30 md:h-[620px]">
      {children}
      {toolbar !== undefined ? <div className="absolute end-2 top-2 z-10 flex gap-1 rounded-md border border-border bg-background/90 p-1 shadow-sm">{toolbar}</div> : null}
    </section>
  );
}

export interface IcfNodeLine {
  key: string;
  text: string;
  qualifier: { value: string; tone: BadgeTone; label: string } | null;
}

/**
 * One box of the chart on the canvas: its name, how many items it holds, its first lines with their qualifiers, and
 * "+n more" for the rest. The whole card is one button; its click bubbles to the canvas node, which opens the box
 * (IcfFlow's onNodeClick), so the card takes no handler. `active` marks the open box; `warning` (when set) says some
 * items still need a qualifier.
 */
export function IcfNodeCard({
  title,
  count,
  lines,
  more,
  empty,
  warning,
  active,
  openLabel,
}: {
  title: string;
  count: string;
  lines: IcfNodeLine[];
  more: string | null;
  empty: string;
  warning: string | null;
  active: boolean;
  openLabel: string;
}) {
  return (
    <button
      type="button"
      aria-label={openLabel}
      className={cn(
        'nodrag nopan grid h-[184px] w-[260px] cursor-pointer content-start gap-2 rounded-lg border bg-card p-3 text-start shadow-sm transition-[box-shadow,border-color] hover:border-primary hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
        active ? 'border-primary ring-2 ring-primary/30' : 'border-border',
      )}
    >
      <span className="flex items-start justify-between gap-2">
        <Text as="span" size="sm" weight="semibold">{title}</Text>
        <Badge tone={lines.length > 0 ? 'primary' : 'outline'}>{count}</Badge>
      </span>
      {lines.length > 0 ? (
        <span className="grid gap-1">
          {lines.map((line) => (
            <span key={line.key} className="flex min-w-0 items-center justify-between gap-2">
              <span dir="auto" className="min-w-0 truncate text-start text-xs text-foreground">{line.text}</span>
              {line.qualifier !== null ? <IcfQualifierBadge value={line.qualifier.value} tone={line.qualifier.tone} label={line.qualifier.label} /> : null}
            </span>
          ))}
          {more !== null ? <Text as="span" size="caption" tone="muted">{more}</Text> : null}
        </span>
      ) : (
        <Text as="span" size="caption" tone="muted">{empty}</Text>
      )}
      {warning !== null ? <Text as="span" size="caption" tone="warning">{warning}</Text> : null}
    </button>
  );
}

/** The WHO diagram's "contextual factors" label: not a box of its own, it joins environmental and personal factors. */
export function IcfContextNode({ label }: { label: string }) {
  return (
    <div className="flex h-[44px] w-[180px] items-center justify-center rounded-full border border-dashed border-border bg-background px-3">
      <Text as="span" size="caption" weight="semibold" tone="muted">{label}</Text>
    </div>
  );
}

/**
 * One item in a box's editor, as a card: a header row (the item's label for its text field, where it was copied from,
 * and its order and delete buttons at the end), the text field, then its controls (IcfItemControls).
 */
export function IcfItemRow({
  label,
  htmlFor,
  note,
  actions,
  field,
  controls,
}: {
  label: string;
  htmlFor: string;
  note: string | null;
  actions: ReactNode;
  field: ReactNode;
  controls: ReactNode;
}) {
  return (
    <li className="grid gap-3 rounded-lg border border-border bg-card p-3">
      <div className="flex min-h-8 items-center justify-between gap-2">
        <div className="flex min-w-0 flex-wrap items-baseline gap-x-2">
          <label htmlFor={htmlFor} className="text-sm font-semibold text-foreground">{label}</label>
          {note !== null ? <Text as="span" size="caption" tone="muted" truncate>{note}</Text> : null}
        </div>
        {actions}
      </div>
      {field}
      {controls}
    </li>
  );
}

/** The list of a box's items in its editor. */
export function IcfItemList({ label, children }: { label: string; children: ReactNode }) {
  return <ul aria-label={label} className="grid gap-3">{children}</ul>;
}

/** One case field in the prefill list: its checkbox (with the field's name), then the value it would copy. */
export function IcfSourceRow({ control, value, note }: { control: ReactNode; value: string; note: string | null }) {
  return (
    <li className="grid gap-1 border-b border-border py-2 last:border-b-0">
      <span className="flex items-center justify-between gap-2">
        {control}
        {note !== null ? <Badge tone="success">{note}</Badge> : null}
      </span>
      <Text as="span" size="sm" tone="muted" preWrap>{value}</Text>
    </li>
  );
}

/** The dashed call-out at the top of a box's editor: how many case fields fit it, and the button that lists them. */
export function IcfPrefillBanner({ text, action }: { text: string; action: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed border-border p-3">
      <Text size="sm" tone="muted">{text}</Text>
      {action}
    </div>
  );
}

/** The prefill panel in a box's editor: a title, what prefilling does, the list of case fields, then its buttons. */
export function IcfPrefillPanel({ title, body, children, actions }: { title: string; body: string; children: ReactNode; actions: ReactNode }) {
  return (
    <div className="grid gap-2 rounded-lg border border-border p-3">
      <Text as="h3" size="sm" weight="semibold">{title}</Text>
      <Text size="caption" tone="muted">{body}</Text>
      <ul aria-label={title}>{children}</ul>
      <div className="flex flex-wrap justify-end gap-2">{actions}</div>
    </div>
  );
}

/** An item's controls, one under the other. */
export function IcfItemControls({ children }: { children: ReactNode }) {
  return <div className="grid gap-3">{children}</div>;
}

/**
 * One control of an item: its label on the left and, when given, `aside` (what the chosen value means) on the right of
 * the same line, then the control. `htmlFor` links the label to a field; a group (the qualifier scale) names itself.
 */
export function IcfItemControl({ label, htmlFor, aside, children }: { label: string; htmlFor?: string; aside?: string; children: ReactNode }) {
  const name = 'text-xs font-medium text-foreground';
  return (
    <div className="grid min-w-0 gap-1.5">
      <div className="flex min-h-4 items-baseline justify-between gap-2">
        {htmlFor !== undefined ? <label htmlFor={htmlFor} className={name}>{label}</label> : <span className={name}>{label}</span>}
        {aside !== undefined ? <Text as="span" size="caption" tone="muted" truncate>{aside}</Text> : null}
      </div>
      {children}
    </div>
  );
}

/** A wide control and the short ICF code on one line, their labels level; the code alone when there is no wide control. */
export function IcfItemControlPair({ main, code }: { main: ReactNode; code: ReactNode }) {
  if (main === null) return <div className="w-32">{code}</div>;
  return <div className="grid grid-cols-[minmax(0,1fr)_8rem] items-start gap-3">{main}{code}</div>;
}

/** An item's order and delete buttons, at the end of its header. */
export function IcfItemActions({ children }: { children: ReactNode }) {
  return <div className="flex shrink-0 items-center gap-1">{children}</div>;
}
