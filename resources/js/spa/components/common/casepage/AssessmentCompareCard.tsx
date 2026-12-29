import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChevronLeftIcon, Icon } from '@/components/common/icons';
import { Switch } from '@/components/common/Switch';
import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n/t';
import type { CellChange } from './assessmentGrid';
import { caseAction } from './CaseControls';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** The earlier form in the session compare's red tone, the later one in its green, so both views read the same. */
const TONE = [
  { head: 'bg-soft-danger text-soft-danger-foreground', cell: 'bg-soft-danger/60' },
  { head: 'bg-soft-success text-soft-success-foreground', cell: 'bg-soft-success/60' },
] as const;

export type CompareSide = { label: string; date: string };

/**
 * Two forms of one template side by side, in place of the open assessment: Back on top, the template's name, the
 * earlier and the later form as tinted chips (red, green, as in the session compare), an optional facts line and the
 * "Show changed rows only" switch (`only`), then the comparison itself (`children`).
 */
export function AssessmentCompareCard({
  title,
  sides,
  summary,
  only,
  onBack,
  children,
}: {
  title: string;
  sides: [CompareSide, CompareSide];
  summary?: string;
  only?: { checked: boolean; onChange: (checked: boolean) => void };
  onBack: () => void;
  children: ReactNode;
}) {
  const header = (
    <div className="flex min-w-0 flex-col gap-2">
      <h2 className="m-0 min-w-0 text-section-title leading-snug font-semibold [overflow-wrap:anywhere]">{text('assess_compare_title', { name: title })}</h2>
      <div className="flex flex-wrap items-center gap-2 text-xs">
        {sides.map((side, index) => (
          <span key={index} className={`rounded-md px-2 py-1 font-medium tabular-nums ${TONE[index]!.head}`}>
            {side.label} · {side.date}
          </span>
        ))}
      </div>
    </div>
  );

  return (
    <Card
      spacing="relaxed"
      header={header}
      headerActions={
        <Button variant="outlined" size="record" faceClassName={caseAction} type="button" icon={<Icon icon={ChevronLeftIcon} mirrored />} onClick={onBack}>
          {text('assess_compare_back')}
        </Button>
      }
    >
      <div className="flex flex-col gap-4">
        {summary !== undefined || only !== undefined ? (
          <div className="flex flex-wrap items-center justify-between gap-2">
            {summary !== undefined ? <output className="text-sm font-medium">{summary}</output> : <span />}
            {only !== undefined ? <Switch id="assessment-compare-changed" checked={only.checked} onChange={only.onChange} label={text('compare_only')} /> : null}
          </div>
        ) : null}
        {children}
      </div>
    </Card>
  );
}

function Value({ value, unit }: { value: number | null; unit: string }) {
  if (value === null) return <span className="text-muted-foreground">—</span>;
  return (
    <bdi dir="ltr">
      {formatNumber(value)}
      {unit}
    </bdi>
  );
}

/**
 * A grid comparison: one line per joint and side ("Knee · Left"), the earlier and the later value in their tones, and
 * the signed change as a chip (muted at 0). `only` hides the unchanged lines; with nothing left it says so.
 */
export function GridComparisonTable({ rows, unit, sides, only }: { rows: CellChange[]; unit: string; sides: [CompareSide, CompareSide]; only: boolean }) {
  const visible = rows.filter((row) => !only || row.changed);
  if (visible.length === 0) return <p className="m-0 text-sm text-muted-foreground">{text(rows.length === 0 ? 'assess_compare_empty' : 'assess_compare_none')}</p>;

  return (
    <div className="overflow-x-auto rounded-md border">
      <table className="w-full border-collapse text-sm tabular-nums">
        <thead className="text-xs">
          <tr>
            <th scope="col" className="bg-band px-3 py-2 text-start font-medium text-muted-foreground">
              {text('compare_measure')}
            </th>
            {sides.map((side, index) => (
              <th key={index} scope="col" className={`px-3 py-2 text-center font-semibold ${TONE[index]!.head}`}>
                {side.label}
                <span className="block font-medium">{side.date}</span>
              </th>
            ))}
            <th scope="col" className="bg-band px-3 py-2 text-center font-medium text-muted-foreground">
              {text('visit_change')}
            </th>
          </tr>
        </thead>
        <tbody>
          {visible.map((row) => (
            <tr key={row.key} data-changed={row.changed || undefined} className="border-t">
              <th scope="row" className="px-3 py-2 text-start font-medium">
                {row.label}
              </th>
              <td className={`px-3 py-2 text-center ${TONE[0].cell}`}>
                <Value value={row.from} unit={unit} />
              </td>
              <td className={`px-3 py-2 text-center font-semibold ${TONE[1].cell}`}>
                <Value value={row.to} unit={unit} />
              </td>
              <td className="px-3 py-2 text-center">
                {row.delta === null ? (
                  <span className="text-muted-foreground">—</span>
                ) : (
                  <bdi dir="ltr" className={`rounded-md px-1.5 py-0.5 text-xs font-semibold ${row.delta === 0 ? 'text-muted-foreground' : 'bg-primary-soft text-primary-ink'}`}>
                    {row.delta > 0 ? '+' : row.delta < 0 ? '−' : ''}
                    {formatNumber(Math.abs(row.delta))}
                    {unit}
                  </bdi>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** Any other template: the two forms read-only, side by side from 48rem of card, each under its tinted label. */
export function CompareColumns({ sides, children }: { sides: [CompareSide, CompareSide]; children: [ReactNode, ReactNode] }) {
  return (
    <div className="@container">
      <div className="grid grid-cols-1 gap-4 @3xl:grid-cols-2">
        {children.map((child, index) => (
          <section key={index} aria-label={`${sides[index]!.label} · ${sides[index]!.date}`} className="flex min-w-0 flex-col gap-2">
            <span className={`self-start rounded-md px-2 py-1 text-xs font-medium tabular-nums ${TONE[index]!.head}`}>
              {sides[index]!.label} · {sides[index]!.date}
            </span>
            {child}
          </section>
        ))}
      </div>
    </div>
  );
}
