import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { PrintTable } from './PrintTable';

/**
 * An ICF chart in print (App\Domains\Injuries\Support\IcfChartPrint): the six WHO boxes laid out as the WHO diagram
 * draws them (health condition on top; body functions, activities and participation in a row; environmental and
 * personal factors under them as the contextual factors), each listing its items with their qualifier. A static
 * picture: the page's interactive canvas (React Flow) is never printed. Used by the chart's PDF and the case report.
 */
export const ICF_BOXES = ['health_condition', 'body', 'activities', 'participation', 'environmental', 'personal'] as const;
export type IcfBox = (typeof ICF_BOXES)[number];

const text = z.string().nullable();

export const icfPrintItemSchema = z.object({
  box: z.enum(ICF_BOXES),
  text: z.string(),
  qualifier: z.number().int().min(0).max(4).nullable(),
  polarity: z.enum(['barrier', 'facilitator']).nullable(),
  code: text,
});

export const icfPrintChartSchema = z.object({
  date: z.string(),
  title: text,
  notes: text,
  items: z.array(icfPrintItemSchema),
});

export const icfPrintChangeSchema = z.object({
  box: z.enum(ICF_BOXES),
  text: z.string(),
  from: z.number().int().nullable(),
  fromPolarity: z.enum(['barrier', 'facilitator']).nullable(),
  to: z.number().int().nullable(),
  toPolarity: z.enum(['barrier', 'facilitator']).nullable(),
});

export type IcfPrintItem = z.infer<typeof icfPrintItemSchema>;
export type IcfPrintChart = z.infer<typeof icfPrintChartSchema>;
export type IcfPrintChange = z.infer<typeof icfPrintChangeSchema>;

/** A qualifier as the chart writes it: `3`, a facilitator `+3`, a barrier `−3`; null for none. */
export function icfQualifierText(qualifier: number | null, polarity: 'barrier' | 'facilitator' | null): string | null {
  if (qualifier === null) return null;
  if (polarity === 'facilitator') return `+${qualifier}`;
  if (polarity === 'barrier') return `−${qualifier}`;
  return String(qualifier);
}

function Item({ item }: { item: IcfPrintItem }) {
  const value = icfQualifierText(item.qualifier, item.polarity);

  return (
    <li className="flex items-start justify-between gap-2 border-b border-muted py-0.5 last:border-b-0">
      <span dir="auto" className="min-w-0 text-start">
        {item.text}
        {item.code !== null ? <span className="ms-1 text-print-meta text-muted-foreground">{item.code}</span> : null}
      </span>
      {value !== null ? (
        <span className="shrink-0 whitespace-nowrap rounded-sm border border-border px-1 text-print-meta font-semibold">{value}</span>
      ) : null}
    </li>
  );
}

function Box({ box, items }: { box: IcfBox; items: IcfPrintItem[] }) {
  const { t } = useT();
  const own = items.filter((item) => item.box === box);

  return (
    <div className="break-inside-avoid rounded-sm border border-foreground p-2">
      <div className="mb-1 text-center text-print-label font-bold uppercase tracking-wide">{t(`print.icf.box_${box}`)}</div>
      {own.length > 0 ? (
        <ul className="text-print-table">
          {own.map((item, index) => <Item key={index} item={item} />)}
        </ul>
      ) : (
        <p className="text-center text-print-table italic text-muted-foreground">{t('print.icf.no_items')}</p>
      )}
    </div>
  );
}

/** A two-way arrow between boxes (print-safe text, no SVG). */
function Link({ vertical = false }: { vertical?: boolean }) {
  return <div aria-hidden="true" className="flex items-center justify-center text-print-label text-muted-foreground">{vertical ? '↕' : '↔'}</div>;
}

/** The six boxes as the WHO diagram lays them out, then the qualifier scale. */
export function IcfDiagram({ chart }: { chart: IcfPrintChart }) {
  const { t } = useT();
  const items = chart.items;

  return (
    <div className="grid gap-1">
      <div className="grid grid-cols-[1fr_1.25rem_1fr_1.25rem_1fr]">
        <div className="col-start-3">
          <Box box="health_condition" items={items} />
        </div>
      </div>
      <Link vertical />
      <div className="grid grid-cols-[1fr_1.25rem_1fr_1.25rem_1fr] items-stretch">
        <Box box="body" items={items} />
        <Link />
        <Box box="activities" items={items} />
        <Link />
        <Box box="participation" items={items} />
      </div>
      <Link vertical />
      <div className="text-center text-print-meta font-semibold uppercase tracking-wide text-muted-foreground">{t('print.icf.contextual')}</div>
      <div className="grid grid-cols-2 gap-5">
        <Box box="environmental" items={items} />
        <Box box="personal" items={items} />
      </div>
      <p className="mt-1 text-print-meta text-muted-foreground">{t('print.icf.scale')}</p>
    </div>
  );
}

/** The qualifier changes between two charts: item, box, first and latest qualifier. */
export function IcfChanges({ changes }: { changes: IcfPrintChange[] }) {
  const { t } = useT();
  const dash = t('print.common.dash');

  return (
    <PrintTable
      columns={[
        { key: 'item', header: t('print.icf.item'), auto: true },
        { key: 'box', header: t('print.icf.box') },
        { key: 'from', header: t('print.icf.first'), align: 'end' },
        { key: 'to', header: t('print.icf.latest'), align: 'end' },
      ]}
      rows={changes.map((change) => ({
        item: change.text,
        box: t(`print.icf.box_${change.box}`),
        from: icfQualifierText(change.from, change.fromPolarity) ?? dash,
        to: icfQualifierText(change.to, change.toPolarity) ?? dash,
      }))}
      empty={t('print.icf.no_changes')}
    />
  );
}
