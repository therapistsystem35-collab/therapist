import { useMemo, useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { CaseCardTitle } from '@/components/common/casepage/CaseRead';
import { EmptyState } from '@/components/common/EmptyState';
import { Icon, PlusIcon, type IconComponent } from '@/components/common/icons';
import { RecordTable, RecordTableCell, RecordTableRow } from '@/components/common/RecordTable';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { ToggleChip } from '@/components/common/ToggleChip';
import type { ProgressSeries } from '@/lib/api/physio/caseProgress';
import { formatServerLabel, intlLocale } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import { progressChartConfig, progressLines, readProgressPalette, withUnit } from './progressChart';
import { ProgressLegend } from './ProgressLegend';
import { defaultJoints, largestChange, recordedJoints } from './progressModel';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** The side toggle's "both" value; the others are the series' column keys. */
const BOTH = '__both';

/**
 * One progress card (ROM or strength): a summary line, a side toggle and joint chips above one line chart (a line per
 * joint and side over the filled forms), and a text legend. One form: its values as a table. None: an empty state with
 * the assign button (`assignId` is the assignable template to preselect, null when it is already assigned).
 */
export function ProgressSeriesCard({
  title,
  icon,
  chartLabel,
  emptyTitle,
  series,
  assignId,
  closed,
  onAssign,
  onOpenAssessments,
}: {
  title: string;
  icon: IconComponent;
  chartLabel: string;
  emptyTitle: string;
  series: ProgressSeries;
  assignId: string | null;
  closed: boolean;
  onAssign: (templateId: string) => void;
  onOpenAssessments: () => void;
}) {
  const { locale } = useLocale();
  const theme = useDocumentTheme();
  const [side, setSide] = useState(BOTH);
  const [chosen, setChosen] = useState<string[] | null>(null);
  const joints = useMemo(() => recordedJoints(series), [series]);
  const shown = (chosen ?? defaultJoints(series)).filter((joint) => joints.includes(joint));
  const sides = side === BOTH ? series.columns.map((column) => column.key) : [side];
  const lines = useMemo(() => progressLines(series, shown, sides), [series, shown.join(','), sides.join(',')]); // eslint-disable-line react-hooks/exhaustive-deps -- keyed by the joined ids
  const labels = series.entries.map((entry) => formatServerLabel(entry.date_label, locale));
  const config = useMemo(
    () => progressChartConfig(series, lines, labels, readProgressPalette(), intlLocale(locale)),
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `theme` re-reads the tokens on a theme switch; `labels` follows series and locale
    [series, lines, theme, locale],
  );
  const change = largestChange(series);
  const lower = (value: string) => value.toLocaleLowerCase(locale);
  const columnLabel = (key: string) => series.columns.find((column) => column.key === key)?.label ?? '';
  const jointLabel = (key: string) => series.rows.find((row) => row.key === key)?.label ?? '';
  const summary = change === null
    ? null
    : text('progress_change_summary', {
        joint: jointLabel(change.row),
        side: lower(columnLabel(change.column)),
        from: withUnit(change.from, series.unit),
        to: withUnit(change.to, series.unit),
        date: formatServerLabel(change.since, locale),
      });

  const header = <CaseCardTitle icon={icon}>{title}</CaseCardTitle>;

  if (!series.available || series.entries.length === 0 || joints.length === 0) {
    return (
      <Card spacing="relaxed" header={header} divided={false}>
        <EmptyState
          appearance="physio"
          size="compact"
          icon={icon}
          title={emptyTitle}
          action={closed ? undefined : assignId === null ? (
            <Button variant="outlined" size="record" type="button" onClick={onOpenAssessments}>{text('progress_open_assessments')}</Button>
          ) : (
            <Button writes variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={() => onAssign(assignId)}>
              {text('progress_assign_template', { name: series.template_name })}
            </Button>
          )}
        />
      </Card>
    );
  }

  if (series.entries.length === 1) {
    const entry = series.entries[0];
    const cell = (joint: string, column: string) => {
      const value = entry?.values[joint]?.[column];
      return typeof value === 'number' ? withUnit(value, series.unit) : '—';
    };

    return (
      <Card spacing="relaxed" header={header} divided={false}>
        <div className="flex flex-col gap-3">
          <RecordTable
            label={title}
            columns={[{ key: 'joint', header: text('progress_joint') }, ...series.columns.map((column) => ({ key: column.key, header: column.label }))]}
          >
            {joints.map((joint) => (
              <RecordTableRow key={joint}>
                <RecordTableCell label={text('progress_joint')}>{jointLabel(joint)}</RecordTableCell>
                {series.columns.map((column) => (
                  <RecordTableCell key={column.key} label={column.label} nowrap>{cell(joint, column.key)}</RecordTableCell>
                ))}
              </RecordTableRow>
            ))}
          </RecordTable>
          <p className="m-0 text-sm leading-normal text-muted-foreground">{text('progress_one_form')}</p>
        </div>
      </Card>
    );
  }

  const toggle = (joint: string, on: boolean) => {
    const base = chosen ?? defaultJoints(series);
    setChosen(on ? [...base, joint] : base.filter((key) => key !== joint));
  };

  return (
    <Card spacing="relaxed" header={header} divided={false}>
      <div className="flex min-w-0 flex-col gap-3">
        {summary === null ? null : <p className="m-0 text-sm leading-normal text-muted-foreground">{summary}</p>}
        <div className="flex min-w-0 flex-col gap-3 md:flex-row md:flex-wrap md:items-center md:gap-x-6">
          {series.columns.length > 1 ? (
            <SegmentedControl
              variant="tint"
              label={text('progress_side')}
              value={side}
              onChange={setSide}
              fillBelow
              options={[...series.columns.map((column) => ({ value: column.key, label: column.label })), { value: BOTH, label: text('progress_both') }]}
            />
          ) : null}
          <div role="group" aria-label={text('progress_joints')} className="flex min-w-0 flex-wrap gap-2">
            {series.rows.filter((row) => joints.includes(row.key)).map((row) => (
              <ToggleChip key={row.key} pressed={shown.includes(row.key)} onPressedChange={(on) => toggle(row.key, on)}>{row.label}</ToggleChip>
            ))}
          </div>
        </div>
        <div className="relative h-[232px] w-full min-w-0 md:h-[280px]">
          <div className="absolute inset-x-0 top-1 bottom-1.5">
            <ChartJs lazy config={config} role="img" aria-label={summary === null ? chartLabel : `${chartLabel}. ${summary}`} />
          </div>
        </div>
        <ProgressLegend label={text('progress_legend')} lines={lines} />
      </div>
    </Card>
  );
}
