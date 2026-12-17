import { useMemo, useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { CaseCardTitle } from '@/components/common/casepage/CaseRead';
import { EmptyState } from '@/components/common/EmptyState';
import { CheckIcon, Icon, PlusIcon, type IconComponent } from '@/components/common/icons';
import { RecordTable, RecordTableCell, RecordTableRow } from '@/components/common/RecordTable';
import { CaseFilterBar, caseAction } from '@/components/common/casepage/CaseControls';
import { Toggle } from '@/components/ui/toggle';
import type { ProgressSeries } from '@/lib/api/physio/caseProgress';
import { formatServerLabel, intlLocale } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';
import { progressChartConfig, progressLines, readProgressPalette, withUnit } from './progressChart';
import { Marker, ProgressLegend } from './ProgressLegend';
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
  series: source,
  onPending,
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
  onPending?: () => void;
  assignId: string | null;
  closed: boolean;
  onAssign: (templateId: string) => void;
  onOpenAssessments: () => void;
}) {
  const { locale } = useLocale();
  const theme = useDocumentTheme();
  const series = useMemo(
    () => ({
      ...source,
      entries: source.entries.filter((entry) =>
        Object.values(entry.values).some((row) => Object.values(row).some((value) => typeof value === 'number')),
      ),
    }),
    [source],
  );
  const excluded = source.entries.length - series.entries.length;
  const notice = excluded > 0 && (
    <p className="text-sm text-muted-foreground">
      {text(excluded === 1 ? 'excluded_one' : 'excluded_many', {
        count: excluded,
      })}
    </p>
  );
  const years = new Set(series.entries.map((entry) => entry.date.slice(0, 4)));
  const [view, setView] = useState('chart');
  const [side, setSide] = useState(BOTH);
  const [chosen, setChosen] = useState<string[] | null>(null);
  const joints = useMemo(() => recordedJoints(series), [series]);
  const shown = useMemo(() => (chosen ?? defaultJoints(series)).filter((joint) => joints.includes(joint)), [chosen, series, joints]);
  const sides = useMemo(() => (side === BOTH ? series.columns.map((column) => column.key) : [side]), [series, side]);
  const lines = useMemo(
    () => progressLines(series, shown, sides).filter((line) => series.entries.some((entry) => entry.values[line.joint]?.[line.column] != null)),
    [series, shown, sides],
  );
  const charts = useMemo(() => {
    const labels = series.entries.map((entry) => formatServerLabel(entry.date_label, locale));
    const palette = readProgressPalette();
    // Keep paired sides together, but give each movement its own range and legend.
    return [...new Set(lines.map((line) => line.joint))].map((joint) => {
      const pair = lines.filter((line) => line.joint === joint);
      return { joint, pair, config: progressChartConfig(series, pair, labels, palette, intlLocale(locale)) };
    });
    // eslint-disable-next-line react-hooks/exhaustive-deps -- read the current palette again when theme changes
  }, [series, lines, theme, locale]);
  const change = largestChange({
    ...series,
    rows: series.rows.filter((row) => shown.includes(row.key)),
    columns: series.columns.filter((col) => sides.includes(col.key)),
  });
  const changes = lines.flatMap((line) => {
    const points = series.entries.flatMap((entry) => {
      const value = entry.values[line.joint]?.[line.column];
      return value == null
        ? []
        : [
            {
              value,
              date: formatServerLabel(entry.date_label, locale),
            },
          ];
    });
    const first = points[0];
    const last = points.at(-1);
    if (!first || !last) return [];
    const diff = Number((last.value - first.value).toFixed(4));
    const signed = (diff > 0 ? '+' : diff < 0 ? '−' : '') + Math.abs(diff);
    return [
      {
        line,
        first,
        last,
        delta: points.length < 2 ? '—' : series.unit === '°' ? signed + '°' : text('grade_delta', { count: signed }),
      },
    ];
  });
  const lower = (value: string) => value.toLocaleLowerCase(locale);
  const columnLabel = (key: string) => series.columns.find((column) => column.key === key)?.label ?? '';
  const jointLabel = (key: string) => series.rows.find((row) => row.key === key)?.label ?? '';
  const summary =
    change === null
      ? null
      : text('progress_change_summary', {
          joint: jointLabel(change.row),
          side: lower(columnLabel(change.column)),
          from: withUnit(change.from, series.unit),
          to: withUnit(change.to, series.unit),
          date: formatServerLabel(change.since, locale),
        });

  const header = (
    <CaseCardTitle icon={icon}>
      {title}
      {years.size === 1 && ' · ' + series.entries[0].date.slice(0, 4)}
    </CaseCardTitle>
  );

  if (!series.available || series.entries.length === 0 || joints.length === 0) {
    return (
      <Card spacing="relaxed" header={header} divided={false}>
        <EmptyState
          appearance="physio"
          size="compact"
          icon={icon}
          title={emptyTitle}
          action={
            closed ? undefined : onPending ? (
              <div className="flex flex-wrap justify-center gap-2">
                <Button variant="primary" type="button" onClick={onPending}>
                  {text('fill_pending')}
                </Button>
                {assignId && (
                  <Button variant="outlined" type="button" onClick={() => onAssign(assignId)}>
                    {text('new_assignment')}
                  </Button>
                )}
              </div>
            ) : assignId === null ? (
              <Button variant="outlined" size="record" faceClassName={caseAction} type="button" onClick={onOpenAssessments}>
                {text('progress_open_assessments')}
              </Button>
            ) : (
              <Button
                writes
                variant="primary"
                size="record"
                faceClassName={caseAction}
                type="button"
                icon={<Icon icon={PlusIcon} />}
                onClick={() => onAssign(assignId)}
              >
                {text('progress_assign_template', {
                  name: series.template_name,
                })}
              </Button>
            )
          }
        />
        {notice}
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
            columns={[
              { key: 'joint', header: text('progress_joint') },
              ...series.columns.map((column) => ({
                key: column.key,
                header: column.label,
              })),
            ]}
          >
            {joints.map((joint) => (
              <RecordTableRow key={joint}>
                <RecordTableCell label={text('progress_joint')}>{jointLabel(joint)}</RecordTableCell>
                {series.columns.map((column) => (
                  <RecordTableCell key={column.key} label={column.label} nowrap>
                    {cell(joint, column.key)}
                  </RecordTableCell>
                ))}
              </RecordTableRow>
            ))}
          </RecordTable>
          <p className="m-0 text-sm leading-normal text-muted-foreground">
            {formatServerLabel(entry.date_label, locale)} · {text('progress_one_form')}
          </p>
          {notice}
        </div>
      </Card>
    );
  }

  const measuresLabel = text(series.unit === '°' ? 'progress_joints' : 'progress_muscles');
  const toggle = (joint: string, on: boolean) => {
    const base = chosen ?? defaultJoints(series);
    setChosen(on ? [...base, joint] : base.filter((key) => key !== joint));
  };

  return (
    <Card
      spacing="relaxed"
      header={header}
      divided={false}
      stackHeaderActions
      headerActions={
        <CaseFilterBar
          label={title + ' · ' + t('kit.view')}
          value={view}
          onChange={setView}
          options={[
            { value: 'chart', label: text('progress_chart_view') },
            { value: 'table', label: text('progress_table_view') },
          ]}
        />
      }
    >
      <div className="flex min-w-0 flex-col gap-3">
        {summary === null ? null : (
          <p className="m-0 rounded-md bg-primary-soft px-3 py-2 text-sm font-medium leading-normal text-primary-ink">{summary}</p>
        )}
        <div className="grid min-w-0 gap-2">
          {series.columns.length > 1 ? (
            <div className="grid items-center gap-1 sm:grid-cols-[6rem_minmax(0,1fr)]">
              <span className="text-[13px] font-medium text-field-label-foreground">{text('progress_side')}</span>
              <CaseFilterBar
                label={text('progress_side')}
                value={side}
                onChange={setSide}
                options={[
                  ...series.columns.map((column) => ({
                    value: column.key,
                    label: column.label,
                  })),
                  { value: BOTH, label: text('progress_both') },
                ]}
              />
            </div>
          ) : null}
          <div className="grid items-center gap-1 sm:grid-cols-[6rem_minmax(0,1fr)]">
            <span className="text-[13px] font-medium text-field-label-foreground">{measuresLabel}</span>
            <div role="group" aria-label={measuresLabel} className="flex min-w-0 flex-wrap gap-1.5">
              {series.rows
                .filter((row) => joints.includes(row.key))
                .map((row) => (
                  <Toggle
                    key={row.key}
                    variant="outline"
                    type="button"
                    className="h-9 gap-1.5 rounded-[8px] border-border bg-card px-4 text-[13px] shadow-none hover:bg-band data-[state=on]:px-1.5 data-[state=on]:border-primary/40 data-[state=on]:bg-primary-soft data-[state=on]:text-primary-ink max-lg:h-11 any-pointer-coarse:h-11"
                    pressed={shown.includes(row.key)}
                    onPressedChange={(on) => toggle(row.key, on)}
                  >
                    {shown.includes(row.key) && <CheckIcon aria-hidden="true" className="size-3.5" />}
                    {row.label}
                  </Toggle>
                ))}
            </div>
          </div>
        </div>
        {changes.length === 0 ? (
          <p>{text('choose_measure')}</p>
        ) : view === 'table' ? (
          <div className="overflow-hidden rounded-lg border border-border">
            <table
              aria-label={title}
              className="w-full table-fixed text-start text-xs tabular-nums sm:text-sm [&_th]:text-start [&_th]:p-1.5 [&_td]:p-1.5 sm:[&_th]:px-3 sm:[&_td]:px-3 [overflow-wrap:anywhere]"
            >
              <thead className="bg-band text-field-label-foreground">
                <tr>
                  <th scope="col" className="w-[31%]">
                    {text('compare_measure')}
                  </th>
                  <th scope="col">{text('first_value')}</th>
                  <th scope="col">{text('last_value')}</th>
                  <th scope="col">{text('visit_change')}</th>
                </tr>
              </thead>
              <tbody>
                {changes.map(({ line, first, last, delta }) => (
                  <tr key={line.joint + ':' + line.column} className="border-t border-border">
                    <th scope="row">
                      <div className="flex flex-wrap items-center gap-x-2">
                        <Marker dashed={line.dashed} />
                        <span>{line.jointLabel}</span>
                        <span className="font-medium text-field-label-foreground">{line.columnLabel}</span>
                      </div>
                    </th>
                    {[first, last].map((point, i) => (
                      <td key={i} className={i ? 'bg-primary-soft/50' : undefined}>
                        <bdi dir="ltr" className="font-semibold">
                          {withUnit(point.value, series.unit)}
                        </bdi>
                        <span className="block text-xs text-field-label-foreground">{point.date}</span>
                      </td>
                    ))}
                    <td>
                      <bdi dir="ltr" className="font-semibold text-primary-ink">
                        {delta}
                      </bdi>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="grid gap-3 lg:grid-cols-2">
            {charts.map(({ joint, pair, config }) => (
              <div key={joint} className="min-w-0 rounded-lg border border-border p-3 only:col-span-full">
                <h3 className="mb-2 text-base font-semibold">{pair[0].jointLabel}</h3>
                <ProgressLegend
                  label={text('progress_legend')}
                  latestLabel={text('last_value')}
                  changeLabel={text('visit_change')}
                  readings={changes
                    .filter(({ line }) => line.joint === joint)
                    .map(({ line, last, delta }) => ({
                      line,
                      latest: withUnit(last.value, series.unit),
                      date: last.date,
                      delta,
                    }))}
                />
                <div className="relative mt-2 h-[232px] w-full min-w-0">
                  <ChartJs
                    lazy
                    config={config}
                    role="img"
                    aria-label={[
                      chartLabel,
                      ...changes
                        .filter(({ line }) => line.joint === joint)
                        .map(({ line, first, last }) =>
                          [
                            line.jointLabel,
                            line.columnLabel,
                            first.date,
                            withUnit(first.value, series.unit),
                            last.date,
                            withUnit(last.value, series.unit),
                          ].join(' · '),
                        ),
                    ].join('. ')}
                  />
                </div>
              </div>
            ))}
          </div>
        )}
        {notice}
      </div>
    </Card>
  );
}
