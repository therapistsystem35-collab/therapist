import { Badge } from '@/components/common/Badge';
import { RecordTable, RecordTableActions, RecordTableButton, RecordTableCell, RecordTableFolded, RecordTableFoldedLine, RecordTableRow } from '@/components/common/RecordTable';
import { formatServerLabel } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

export type TemplateEntryRow = {
  id: string;
  name: string;
  filled: boolean;
  assigned_at_label: string | null;
  filled_at_label: string | null;
};

export type TemplateEntryTableProps<Row extends TemplateEntryRow = TemplateEntryRow> = {
  /** The table's accessible name. */
  label: string;
  rows: Row[];
  /** The case or session is closed: no Fill, no Delete. */
  closed: boolean;
  /** An unfilled template may be deleted while open (session: true, case: false). */
  deleteUnfilled: boolean;
  /** An unfilled template of a closed owner still offers View (session: true, case: false). */
  viewWhenClosedUnfilled: boolean;
  onFill: (row: Row) => void;
  onView: (row: Row) => void;
  onDelete: (row: Row) => void;
};

/** Under 48rem of table (the session pane, an open sidebar) the two dates move under the name, which keeps the free width. */
const FOLD_DATES = '@3xl';

/**
 * Assigned templates, one row each: name (takes the free width), assigned date, one status badge, last filled date
 * (blank when unfilled) and the row actions. Shared by the case Assessments tab and the session's assessments.
 */
export function TemplateEntryTable<Row extends TemplateEntryRow = TemplateEntryRow>({
  label,
  rows,
  closed,
  deleteUnfilled,
  viewWhenClosedUnfilled,
  onFill,
  onView,
  onDelete,
}: TemplateEntryTableProps<Row>) {
  const { locale } = useLocale();
  const day = (value: string | null) => (value ? formatServerLabel(value, locale) : '');

  return (
    <RecordTable
      label={label}
      columns={[
        { key: 'name', header: text('template_name') },
        { key: 'assigned', header: text('assigned'), width: 'date', hideBelow: FOLD_DATES },
        { key: 'status', header: text('status'), width: 'short' },
        { key: 'filled', header: text('last_filled_column'), width: 'date', hideBelow: FOLD_DATES },
        { key: 'actions', header: '', width: 'actions' },
      ]}
    >
      {rows.map((row) => {
        const name = (action: string) =>
          row.assigned_at_label
            ? text('template_action_assigned', { action, name: row.name, date: day(row.assigned_at_label) })
            : text('template_action', { action, name: row.name });
        const canFill = !row.filled && !closed;
        const canView = row.filled || (closed && viewWhenClosedUnfilled);
        const canDelete = !closed && (row.filled || deleteUnfilled);
        const assigned = day(row.assigned_at_label);
        const filled = row.filled ? day(row.filled_at_label) : '';

        return (
          <RecordTableRow key={row.id}>
            <RecordTableCell label={text('template_name')}>
              <span title={row.name} className="block min-w-0 truncate">{row.name}</span>
              {assigned !== '' || filled !== '' ? (
                <RecordTableFoldedLine>
                  {assigned !== '' ? <RecordTableFolded below={FOLD_DATES} label={text('assigned')}>{assigned}</RecordTableFolded> : null}
                  {filled !== '' ? <RecordTableFolded below={FOLD_DATES} label={text('last_filled_column')}>{filled}</RecordTableFolded> : null}
                </RecordTableFoldedLine>
              ) : null}
            </RecordTableCell>
            <RecordTableCell label={text('assigned')} hideBelow={FOLD_DATES}>{assigned}</RecordTableCell>
            <RecordTableCell label={text('status')}>
              <Badge tone={row.filled ? 'success' : 'warning'}>{row.filled ? text('filled') : text('not_filled')}</Badge>
            </RecordTableCell>
            <RecordTableCell label={text('last_filled_column')} hideBelow={FOLD_DATES}>{filled}</RecordTableCell>
            <RecordTableCell label="">
              <RecordTableActions spacing="comfortable">
                {canFill ? <RecordTableButton tone="secondary" label={name(text('fill'))} onClick={() => onFill(row)}>{text('fill')}</RecordTableButton> : null}
                {canView ? <RecordTableButton tone="secondary" label={name(text('view'))} onClick={() => onView(row)}>{text('view')}</RecordTableButton> : null}
                {canDelete ? <RecordTableButton tone="ghost-danger" label={name(text('delete'))} onClick={() => onDelete(row)}>{text('delete')}</RecordTableButton> : null}
              </RecordTableActions>
            </RecordTableCell>
          </RecordTableRow>
        );
      })}
    </RecordTable>
  );
}
