import { ChevronDownIcon } from '@/components/common/icons';
import { useState } from 'react';
import type { SessionExerciseRow } from '@/lib/api/physio/caseSession';
import { formatServerLabel } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { cn } from '@/lib/cn';
import { frequencyParts, panelText, SIDE_KEYS } from '../session/sessionFormat';
import { delta, doseFields, fieldChanged, type ExerciseMatch, type pairedMeasurements } from './compareRows';

export const visitTone = [
  {
    surface: 'bg-soft-danger/60',
    label: 'text-soft-danger-foreground',
    header: 'bg-soft-danger',
    edge: 'border-t-destructive',
  },
  {
    surface: 'bg-soft-success/60',
    label: 'text-soft-success-foreground',
    header: 'bg-soft-success',
    edge: 'border-t-success',
  },
];

const visit = (i: number, number: number | null) => (
  <span className={cn('me-1 text-xs font-semibold', visitTone[i].label)}>
    {t(i ? 'physio.patients_case_detail_page.visit_later' : 'physio.patients_case_detail_page.visit_earlier')} <bdi dir="ltr">#{number ?? '—'}</bdi>
  </span>
);

const text = (key: string) => t(`physio.patients_case_detail_page.compare_${key}`);

export function Difference({ from, to, unit = '' }: { from: number | null; to: number | null; unit?: string }) {
  const change = delta(from, to);
  if (change === null) return null;
  return (
    <bdi
      dir="ltr"
      className={cn(
        'rounded-md px-1.5 py-0.5 text-xs font-semibold tabular-nums',
        change === '0' ? 'text-muted-foreground' : 'bg-primary-soft text-primary-ink',
      )}
    >
      {unit === 'minutes' ? panelText('minutes', { count: change.replace('-', '−') }) : change.replace('-', '−') + unit}
    </bdi>
  );
}

function prescription(row: SessionExerciseRow | null) {
  if (!row) return '—';
  const parts = [
    row.sets !== null && row.reps !== null ? (
      <bdi key="dose" dir="ltr">
        {row.sets} × {row.reps}
      </bdi>
    ) : row.sets !== null ? (
      panelText('col_sets') + ' ' + row.sets
    ) : row.reps !== null ? (
      panelText('col_reps') + ' ' + row.reps
    ) : null,
    row.duration_seconds !== null ? panelText('duration_sec', { count: row.duration_seconds }) : null,
    row.weight !== null ? panelText('weight_kg', { count: row.weight }) : null,
    row.side ? panelText(SIDE_KEYS[row.side]) : null,
  ].filter((item) => item !== null);
  if (parts.length === 0) {
    if (row.times_per_day !== null || row.days_per_week !== null) return frequencyParts(row).join(' · ');
    return text('missing');
  }
  return parts.map((part, i) => (
    <span key={i}>
      {i > 0 && ' · '}
      {part}
    </span>
  ));
}

const statusKey = {
  added: 'exercise_added',
  removed: 'exercise_removed',
  changed: 'modified',
  same: 'unchanged',
};
type Field = (typeof doseFields)[number];
const fieldTitle = (key: Field) => panelText('field_' + (key === 'duration_seconds' ? 'duration' : key));
const value = (row: SessionExerciseRow | null, key: Field) => {
  if (!row) return '—';
  if (row[key] == null || row[key] === '') return text('missing');
  return key === 'side' && row.side ? panelText(SIDE_KEYS[row.side]) : row[key];
};

export function ExerciseComparison({ match, expanded, numbers }: { numbers: (number | null)[]; match: ExerciseMatch; expanded: boolean }) {
  const [override, setOverride] = useState<boolean>();
  const open = override ?? expanded;
  const { a, b, status } = match;
  const fields = doseFields.filter((key) => a?.[key] != null || b?.[key] != null);
  const changes = a && b ? fields.filter((key) => fieldChanged(a, b, key)) : [];
  return (
    <div className="border-t border-border py-2 text-sm print:break-inside-avoid">
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOverride(!open)}
        className="grid min-h-11 w-full cursor-pointer grid-cols-1 gap-2 rounded-md px-2 py-2 text-start hover:bg-muted lg:grid-cols-[1.2fr_1fr_1fr]"
      >
        <span className="flex flex-wrap items-center gap-2 lg:col-span-1">
          <span className="print:hidden" aria-hidden>
            <ChevronDownIcon className={cn('size-4 text-muted-foreground transition-transform', open && 'rotate-180')} />
          </span>
          <bdi className="font-semibold">{a?.name ?? b?.name}</bdi>
          <span
            className={cn(
              'rounded px-1.5 py-0.5 text-xs font-medium',
              status === 'same' ? 'text-muted-foreground' : 'bg-primary-soft text-primary-ink',
            )}
          >
            {match.check ? text('check') : changes.includes('side') ? text('side_changed') : text(statusKey[status])}
          </span>
        </span>
        {[a, b].map((row, i) => (
          <span key={i} className={cn('self-stretch rounded-md px-2 py-2 tabular-nums [&>span]:whitespace-nowrap', visitTone[i].surface)}>
            <span className="lg:hidden">{visit(i, numbers[i])}</span>
            {prescription(row)}
          </span>
        ))}
        {changes.length > 0 && (
          <span className="col-span-full flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground">
            {changes.map((key) => {
              const from = a?.[key];
              const to = b?.[key];
              return (
                <span key={key} className="inline-flex items-center gap-1.5">
                  <span>{fieldTitle(key)}</span>{' '}
                  {typeof from === 'number' && typeof to === 'number' ? (
                    <Difference from={from} to={to} />
                  ) : (
                    <span className="font-medium text-foreground">
                      {from == null ? text('exercise_added') : to == null ? text('missing') : text('modified')}
                    </span>
                  )}
                </span>
              );
            })}
          </span>
        )}
      </button>
      <div className={cn(!open && 'hidden print:block')}>
        {fields.map((key) => (
          <div
            key={key}
            className={cn('grid grid-cols-1 gap-2 rounded-md px-2 py-1.5 lg:grid-cols-[1.2fr_1fr_1fr]', changes.includes(key) && 'bg-primary-soft')}
          >
            <span className="text-muted-foreground lg:col-span-1">{fieldTitle(key)}</span>
            {[a, b].map((row, i) => (
              <div key={i}>
                <span className="lg:hidden">{visit(i, numbers[i])}</span>
                <bdi dir="auto">{value(row, key)}</bdi>
              </div>
            ))}
          </div>
        ))}
      </div>
    </div>
  );
}

export type MeasurementPair = NonNullable<ReturnType<typeof pairedMeasurements>>;

export function Measurements({ pair, only, numbers }: { pair: MeasurementPair; only: boolean; numbers: (number | null)[] }) {
  const { locale } = useLocale();
  const { series, first, second, rows } = pair;
  const visible = rows.filter((row) => !only || row.from !== row.to);
  if (!visible.length) return null;
  return (
    <div className="mt-4">
      <h4 className="mb-1 font-semibold">{series.template_name}</h4>
      <p className="text-xs text-muted-foreground">{text('latest_reading')}</p>
      <div className="lg:hidden">
        {visible.map(({ name, from, to }) => (
          <div key={name} className="mt-2 grid gap-1 border-t border-border pt-2 tabular-nums">
            <strong>{name}</strong>
            {[first, second].map((entry, i) => (
              <div key={i} className="flex flex-wrap items-center gap-2">
                {visit(i, numbers[i])}
                <bdi dir="ltr">
                  {i === 0 ? from : to}
                  {series.unit}
                </bdi>
                <span className="text-xs text-muted-foreground">{formatServerLabel(entry.date_label, locale)}</span>
              </div>
            ))}
            <span>
              {text('difference')} <Difference from={from} to={to} unit={series.unit === '°' ? '°' : ''} />
            </span>
          </div>
        ))}
      </div>
      <table className="mt-2 hidden w-full table-fixed text-start text-sm tabular-nums lg:table">
        <thead>
          <tr className="text-muted-foreground">
            <th className="w-[34%] py-2 text-start">{text('measure')}</th>
            {[first, second].map((entry, i) => (
              <th key={i} className={cn(visitTone[i].header, visitTone[i].label)}>
                {visit(i, numbers[i])}
                <span className="block text-xs font-medium">{formatServerLabel(entry.date_label, locale)}</span>
              </th>
            ))}
            <th>{text('difference')}</th>
          </tr>
        </thead>
        <tbody>
          {visible.map(({ name, from, to }) => (
            <tr key={name} className="border-t border-border text-center">
              <th className="py-2 text-start font-medium">{name}</th>
              <td className={visitTone[0].surface}>
                <bdi dir="ltr">
                  {from}
                  {series.unit}
                </bdi>
              </td>
              <td className={cn(visitTone[1].surface, 'font-semibold')}>
                <bdi dir="ltr">
                  {to}
                  {series.unit}
                </bdi>
              </td>
              <td>
                <Difference from={from} to={to} unit={series.unit === '°' ? '°' : ''} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
