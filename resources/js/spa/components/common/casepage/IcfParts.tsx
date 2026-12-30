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

/** One item in a box's editor: its text field, then its controls (qualifier, polarity, code, order, delete) under it. */
export function IcfItemRow({ field, controls }: { field: ReactNode; controls: ReactNode }) {
  return (
    <li className="grid gap-2 rounded-lg border border-border bg-card p-3">
      {field}
      <div className="flex flex-wrap items-end gap-2">{controls}</div>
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

const CONTROL_WIDTH = {
  qualifier: 'min-w-[15rem] flex-1',
  polarity: 'min-w-[12rem]',
  code: 'w-28',
} as const;

/**
 * One control of an item in a box's editor, sized for what it holds: the qualifier scale (grows), barrier or
 * facilitator, or the short ICF code. `label` and `note` sit above and under it; a control with its own Field
 * label passes neither.
 */
export function IcfItemControl({ kind, label, note, children }: { kind: keyof typeof CONTROL_WIDTH; label?: string; note?: string; children: ReactNode }) {
  return (
    <div className={cn('grid gap-1', CONTROL_WIDTH[kind])}>
      {label !== undefined ? <Text as="span" size="caption" weight="medium">{label}</Text> : null}
      {children}
      {note !== undefined ? <Text as="span" size="caption" tone="muted">{note}</Text> : null}
    </div>
  );
}

/** An item's order and delete buttons, at the end of its controls. */
export function IcfItemActions({ children }: { children: ReactNode }) {
  return <div className="ms-auto flex items-center gap-1">{children}</div>;
}
