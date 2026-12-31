import { useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { ArrowRightIcon, Icon, LayoutGridIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { RecordTable, RecordTableActions, RecordTableCell, RecordTableRow } from '@/components/common/RecordTable';
import { caseAction, caseIconAction } from '@/components/common/casepage/CaseControls';
import { CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { Text } from '@/components/common/Text';
import { formatDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { useCaseIcf, useDeleteIcfChart, type CaseIcf, type IcfChartRecord } from '../../../../../lib/api/physio/caseIcf';
import { IcfCompare } from './IcfCompare';
import { IcfEditor } from './IcfEditor';
import { ICF_BOXES, formFromChart, isRated, itemsOf } from './icfModel';
import { text } from './icfText';

type View = { mode: 'list' } | { mode: 'edit'; chart: IcfChartRecord | null; version: number };

/** "4 items · 3 rated" for a chart's row. */
function summary(chart: IcfChartRecord): string {
  const items = formFromChart(chart).items;
  const rated = items.filter((item) => isRated(item.box) && item.qualifier !== null).length;
  const boxes = ICF_BOXES.filter((box) => itemsOf(items, box).length > 0).length;
  return text('chart_summary', { items: items.length, rated, boxes });
}

/**
 * ICF: the case's ICF charts (WHO International Classification of Functioning), newest first, with New chart, open
 * (edit while the case is open), delete and compare. A chart opens on its canvas of six connected boxes.
 */
export function CaseIcfTab({ patientId, caseId, guard }: { patientId: string; caseId: string; guard: (action: () => void) => void }) {
  const { locale } = useLocale();
  const query = useCaseIcf(patientId, caseId);
  const remove = useDeleteIcfChart(patientId, caseId);
  const [view, setView] = useState<View>({ mode: 'list' });
  const [deleting, setDeleting] = useState<IcfChartRecord | null>(null);
  const data = query.data;
  const closed = data?.closed ?? false;

  const open = (chart: IcfChartRecord | null) => setView((current) => ({ mode: 'edit', chart, version: current.mode === 'edit' ? current.version + 1 : 0 }));
  const onSaved = (list: CaseIcf) => {
    const saved = list.charts.find((row) => row.id === list.saved_id) ?? null;
    if (saved) open(saved);
    else setView({ mode: 'list' });
  };
  const day = (chart: IcfChartRecord) => formatDay(chart.chart_date, locale) ?? chart.chart_date;

  if (query.isPending) {
    return <Card spacing="relaxed" divided={false}><CaseEmptyLine>{text('loading')}</CaseEmptyLine></Card>;
  }
  if (query.isError || data === undefined) {
    return <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />;
  }

  if (view.mode === 'edit') {
    return (
      <IcfEditor
        key={view.version}
        patientId={patientId}
        caseId={caseId}
        chart={view.chart}
        sources={data.sources}
        readOnly={closed}
        onSaved={onSaved}
        onBack={() => guard(() => setView({ mode: 'list' }))}
      />
    );
  }

  const newButton = closed ? null : (
    <Button writes variant="primary" size="record" faceClassName={caseAction} icon={<Icon icon={PlusIcon} />} onClick={() => open(null)}>
      {text('new_chart')}
    </Button>
  );
  const charts = data.charts;
  const emptyHint = closed ? text('no_charts_closed') : text('no_charts_hint');

  const list = charts.length === 0 ? (
    <EmptyState appearance="physio" size="compact" icon={LayoutGridIcon} title={text('no_charts')} description={emptyHint} action={newButton ?? undefined} />
  ) : (
    <RecordTable
      label={text('history')}
      columns={[
        { key: 'date', header: text('date'), width: 'date' },
        { key: 'title', header: text('title') },
        { key: 'summary', header: text('contents') },
        { key: 'actions', header: '', width: closed ? 'icon-actions' : 'icon-actions-3' },
      ]}
    >
      {charts.map((chart, index) => {
        const date = day(chart);
        return (
          <RecordTableRow key={chart.id} onOpen={() => open(chart)}>
            <RecordTableCell label={text('date')}>{date}</RecordTableCell>
            <RecordTableCell label={text('title')}>
              {chart.title ?? text('untitled')}
              {index === 0 ? <> <Badge tone="primary">{text('latest')}</Badge></> : null}
            </RecordTableCell>
            <RecordTableCell label={text('contents')} tone="muted">{summary(chart)}</RecordTableCell>
            <RecordTableCell label="">
              <RecordTableActions spacing="comfortable">
                <Button variant="outlined" size="record" faceClassName={caseIconAction} iconOnly aria-label={text('open_chart', { date })} icon={<Icon icon={ArrowRightIcon} mirrored />} onClick={() => open(chart)}>
                  {text('open')}
                </Button>
                {closed ? null : (
                  <Button writes variant="outlined" size="record" faceClassName={caseIconAction} iconOnly aria-label={text('delete_chart', { date })} icon={<Icon icon={Trash2Icon} />} onClick={() => setDeleting(chart)}>
                    {text('delete')}
                  </Button>
                )}
              </RecordTableActions>
            </RecordTableCell>
          </RecordTableRow>
        );
      })}
    </RecordTable>
  );

  return (
    <>
      <div className="grid gap-4">
        <Card spacing="relaxed" divided={false} title={charts.length > 0 ? text('history') : undefined} headerActions={charts.length > 0 ? (newButton ?? undefined) : undefined}>
          {list}
        </Card>
        {charts.length > 0 ? <IcfCompare charts={charts} /> : null}
        <Text size="caption" tone="muted">{text('about')}</Text>
      </div>

      <ConfirmModal
        writes
        title={text('delete_title')}
        dialogId="case-icf-delete"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
        }}
        confirmLabel={text('delete')}
        busy={remove.isPending}
        busyLabel={text('deleting')}
        variant="danger"
        body={text('delete_body', { date: deleting ? day(deleting) : '' })}
      />
    </>
  );
}
