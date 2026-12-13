import { Children, createContext, useContext, type ReactNode } from 'react';
import { CASE_FIELD_LABEL, CASE_READING_TEXT, CASE_SUBHEADING } from './caseReading';
import { CaseClamp } from './CaseLongText';
import { CaseLinkButton } from './CaseRead';

/*
 * The one read pattern for labelled text on the case page: a list of rows, the label always above its value at every
 * width (13px, medium, `field-label-foreground`), a hairline between rows, no field background, border or tint. Values are
 * capped at 70 characters wide whatever the card width. `compact` rows (Activities) are tighter. Tokens and logical properties only.
 */

type Density = 'default' | 'compact';

const DensityContext = createContext<Density>('default');

/** A list of `CaseField` rows (a `<dl>`), a hairline between rows. */
export function CaseFieldList({ density = 'default', children }: { density?: Density; children?: ReactNode }) {
  return (
    <DensityContext.Provider value={density}>
      <dl className="m-0 flex flex-col divide-y divide-border">{children}</dl>
    </DensityContext.Provider>
  );
}

const ROW: Record<Density, string> = {
  default: 'flex min-w-0 flex-col gap-1.5 py-5 first:pt-0 last:pb-0',
  compact: 'flex min-w-0 flex-col gap-1.5 py-3 first:pt-0 last:pb-0',
};
const VALUE = `m-0 min-w-0 max-w-[70ch] ${CASE_READING_TEXT} text-foreground [overflow-wrap:anywhere]`;

/** One labelled row: the label above its value. */
export function CaseField({ label, children }: { label: ReactNode; children: ReactNode }) {
  const density = useContext(DensityContext);

  return (
    <div data-slot="case-field" className={ROW[density]}>
      <dt className={`m-0 flex min-w-0 items-start gap-1.5 ${CASE_FIELD_LABEL}`}>
        <span className="min-w-0">{label}</span>
      </dt>
      <dd className={VALUE}>{children}</dd>
    </div>
  );
}

/** Field groups under small subheadings, a hairline between groups; renders nothing when there are no groups. */
export function CaseFieldGroups({ children }: { children?: ReactNode }) {
  if (Children.toArray(children).length === 0) {
    return null;
  }

  return (
    <div data-slot="case-field-groups" className="flex min-w-0 flex-col divide-y divide-border *:py-5 [&>*:first-child]:pt-0 [&>*:last-child]:pb-0">
      {children}
    </div>
  );
}

/** One group: a 13px semibold subheading (an H3) over its `CaseFieldList`. */
export function CaseFieldGroup({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div data-slot="case-field-group" className="flex min-w-0 flex-col gap-3">
      <h3 className={CASE_SUBHEADING}>{title}</h3>
      {children}
    </div>
  );
}

/** A field's empty value in muted text, an optional inline action ("Add") and an optional smaller hint under it. */
export function CaseFieldEmpty({
  children,
  hint,
  action,
  actionLabel,
  onAction,
}: {
  children: ReactNode;
  hint?: ReactNode;
  action?: ReactNode;
  actionLabel?: string;
  onAction?: () => void;
}) {
  const hasHint = hint !== undefined && hint !== null && hint !== false && hint !== '';

  return (
    <span className="flex flex-col gap-1 text-sm leading-normal text-muted-foreground">
      <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
        <span className="min-w-0">{children}</span>
        {action && onAction ? (
          <CaseLinkButton writes label={actionLabel} onClick={onAction}>
            {action}
          </CaseLinkButton>
        ) : null}
      </span>
      {hasHint ? <span className="text-[13px]">{hint}</span> : null}
    </span>
  );
}

/** Items one per line in a simple bulleted list (medication). */
export function CaseFieldItems({ items }: { items: string[] }) {
  return (
    <CaseClamp watch={items.join('\n')}>
      <ul className={`m-0 list-disc space-y-1 ps-5 marker:text-muted-foreground ${CASE_READING_TEXT}`}>
        {items.map((item, index) => (
          <li key={`${index}-${item}`} className="whitespace-pre-wrap [overflow-wrap:anywhere]">
            {item}
          </li>
        ))}
      </ul>
    </CaseClamp>
  );
}

export type CaseFact = { label: string; value: string };

/** A compact facts line: label and value pairs on one wrapping row, no tiles. */
export function CaseFactsLine({ items }: { items: CaseFact[] }) {
  return (
    <dl data-slot="case-facts" className="m-0 flex flex-wrap items-center gap-x-6 gap-y-2">
      {items.map((item) => (
        <div key={item.label} className="flex min-w-0 items-center gap-2">
          <dt className={`flex shrink-0 items-center gap-1.5 ${CASE_FIELD_LABEL}`}>
            <span>{item.label}</span>
          </dt>
          <dd className="m-0 min-w-0 text-sm leading-[1.6] font-medium text-foreground [overflow-wrap:anywhere]">{item.value}</dd>
        </div>
      ))}
    </dl>
  );
}
