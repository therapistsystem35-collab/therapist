import { useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { IcfQualifierBadge } from '@/components/common/casepage/IcfParts';
import { Field } from '@/components/common/Field';
import { RecordTable, RecordTableCell, RecordTableRow } from '@/components/common/RecordTable';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { formatDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import type { IcfChartRecord } from '../../../../../lib/api/physio/caseIcf';
import { changeDirection, formFromChart, matchItems, qualifierText, qualifierTone, type IcfItem } from './icfModel';
import { boxName, qualifierName, text } from './icfText';

const DIRECTION_TONE = { better: 'success', worse: 'danger', same: 'neutral', unknown: 'outline' } as const;

function Qualifier({ item }: { item: IcfItem }) {
  const value = qualifierText(item.qualifier, item.polarity);
  if (value === null || item.qualifier === null) return <Text as="span" size="sm" tone="muted">{text('not_rated')}</Text>;
  const label = item.polarity === null ? qualifierName(item.qualifier) : `${text(item.polarity)} · ${qualifierName(item.qualifier)}`;
  return <IcfQualifierBadge value={value} tone={qualifierTone(item.qualifier, item.polarity)} label={label} />;
}

/**
 * Two charts side by side: every rated item both have (matched by text, else by the case field it came from), with
 * its qualifier then and now and whether it got better. The earlier chart defaults to the oldest, the later one to
 * the newest. `charts` is newest first.
 */
export function IcfCompare({ charts }: { charts: IcfChartRecord[] }) {
  const { locale } = useLocale();
  const [fromIndex, setFromIndex] = useState(charts.length - 1);
  const [toIndex, setToIndex] = useState(0);

  if (charts.length < 2) {
    return (
      <Card spacing="relaxed" divided={false} title={text('compare')}>
        <Text size="sm" tone="muted">{text('compare_need_two')}</Text>
      </Card>
    );
  }

  const from = charts[Math.min(fromIndex, charts.length - 1)] as IcfChartRecord;
  const to = charts[Math.min(toIndex, charts.length - 1)] as IcfChartRecord;
  const label = (chart: IcfChartRecord) => {
    const date = formatDay(chart.chart_date, locale) ?? chart.chart_date;
    return chart.title !== null ? `${date} · ${chart.title}` : date;
  };
  const pairs = from.id === to.id ? [] : matchItems(formFromChart(from).items, formFromChart(to).items);
  const picker = (id: string, title: string, value: number, onChange: (index: number) => void) => (
    <Field id={id} label={title}>
      <Select value={String(value)} onChange={(event) => onChange(Number(event.target.value))}>
        {charts.map((chart, index) => <option key={chart.id} value={String(index)}>{label(chart)}</option>)}
      </Select>
    </Field>
  );

  return (
    <Card spacing="relaxed" divided={false} title={text('compare')}>
      <div className="grid gap-4">
        <div className="grid gap-4 md:grid-cols-2">
          {picker('icf-compare-from', text('compare_from'), fromIndex, setFromIndex)}
          {picker('icf-compare-to', text('compare_to'), toIndex, setToIndex)}
        </div>
        {from.id === to.id ? (
          <Text size="sm" tone="muted">{text('compare_pick_two')}</Text>
        ) : pairs.length === 0 ? (
          <Text size="sm" tone="muted">{text('compare_none')}</Text>
        ) : (
          <RecordTable
            label={text('compare')}
            columns={[
              { key: 'item', header: text('item') },
              { key: 'box', header: text('component') },
              { key: 'from', header: label(from), width: 'short' },
              { key: 'to', header: label(to), width: 'short' },
              { key: 'change', header: text('change'), width: 'short' },
            ]}
          >
            {pairs.map(([before, after]) => {
              const direction = changeDirection(before, after);
              return (
                <RecordTableRow key={after.id}>
                  <RecordTableCell label={text('item')}>{after.text}</RecordTableCell>
                  <RecordTableCell label={text('component')} tone="faint">{boxName(after.box)}</RecordTableCell>
                  <RecordTableCell label={label(from)}><Qualifier item={before} /></RecordTableCell>
                  <RecordTableCell label={label(to)}><Qualifier item={after} /></RecordTableCell>
                  <RecordTableCell label={text('change')}><Badge tone={DIRECTION_TONE[direction]}>{text(`change_${direction}`)}</Badge></RecordTableCell>
                </RecordTableRow>
              );
            })}
          </RecordTable>
        )}
      </div>
    </Card>
  );
}
