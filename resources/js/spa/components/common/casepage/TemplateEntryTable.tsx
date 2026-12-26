import { caseAction, caseIconAction } from './CaseControls';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EllipsisIcon, EyeIcon, Icon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import { Badge } from '@/components/common/Badge';
import { OutlinedAction } from '@/components/common/RowActionOutlined';
import type { RowAction } from '@/components/common/rowActionTypes';
import {
  RecordTable,
  RecordTableActions,
  RecordTableCell,
  RecordTableFolded,
  RecordTableFoldedLine,
  RecordTableRow,
} from '@/components/common/RecordTable';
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
  menuActions?: boolean;
  editFilled?: boolean;
  /** An unfilled template of a closed owner still offers View (session: true, case: false). */
  viewWhenClosedUnfilled: boolean;
  onFill: (row: Row) => void;
  onView: (row: Row) => void;
  onDelete: (row: Row) => void;
};

/** A record-page outlined icon square whose accessible name is the whole `name` ("View Pain Assessment, assigned …"). */
function Square({ name, action }: { name: string; action: Omit<RowAction, 'label'> & { title: string } }) {
  return <OutlinedAction action={{ ...action, label: name }} row="" separator="" large={false} />;
}

/** Under 48rem of table (the session pane, an open sidebar) the two dates move under the name, which keeps the free width. */
const FOLD_DATES = '@3xl';

/**
 * Assigned templates, one row each: name (takes the free width), assigned date, one status badge, last filled date
 * (with an explicit empty state) and the row actions. Shared by the case Assessments tab and the session's assessments.
 */
export function TemplateEntryTable<Row extends TemplateEntryRow = TemplateEntryRow>({
  label,
  rows,
  closed,
  deleteUnfilled,
  menuActions = false,
  editFilled = false,
  viewWhenClosedUnfilled,
  onFill,
  onView,
  onDelete,
}: TemplateEntryTableProps<Row>) {
  const { locale } = useLocale();
  const day = (value: string | null) => (value ? formatServerLabel(value, locale) : '');

  return (
    <div className="max-lg:[&_button]:min-h-11 max-lg:[&_button]:min-w-11 [&_th]:text-foreground! lg:[&_td]:align-middle! lg:[&_td]:py-1.5! lg:[&_td:last-child]:border-s-0! [&_th]:bg-band [&_th]:border-s-0! max-lg:[&_tr]:grid-cols-2 max-lg:[&_td:first-child]:col-span-full max-lg:[&_td:last-child]:border-s-0! max-lg:[&_td:last-child]:self-center max-lg:[&_td:first-child_span[title]]:font-semibold">
      <RecordTable
        label={label}
        columns={[
          { key: 'name', header: text('template_name') },
          { key: 'assigned', header: text('assigned'), width: 'date', hideBelow: FOLD_DATES },
          { key: 'status', header: text('status'), width: 'short' },
          { key: 'filled', header: text('last_filled_column'), width: 'date', hideBelow: FOLD_DATES },
          { key: 'actions', header: '', width: editFilled && !closed ? 'row-actions' : 'actions' },
        ]}
      >
        {rows.map((row) => {
          const name = (action: string) =>
            row.assigned_at_label
              ? text('template_action_assigned', { action, name: row.name, date: day(row.assigned_at_label) })
              : text('template_action', { action, name: row.name });
          const canEdit = editFilled && row.filled && !closed;
          const canFill = !row.filled && !closed;
          const partial = !row.filled && !!row.filled_at_label;
          const canView = row.filled || (closed && partial) || (closed && viewWhenClosedUnfilled);
          const canDelete = !closed && (row.filled || deleteUnfilled);
          const assigned = day(row.assigned_at_label);
          const filled = day(row.filled_at_label);
          const stamp = filled.match(/^(.+?)\s+(\d{1,2}:\d{2}.*)$/u);

          return (
            <RecordTableRow key={row.id}>
              <RecordTableCell label={text('template_name')}>
                <span title={row.name} className="block min-w-0 whitespace-normal [overflow-wrap:anywhere]">
                  {row.name}
                </span>
                {assigned !== '' || filled !== '' ? (
                  <RecordTableFoldedLine>
                    {assigned !== '' ? (
                      <RecordTableFolded below={FOLD_DATES} label={text('assigned')}>
                        {assigned}
                      </RecordTableFolded>
                    ) : null}
                    <RecordTableFolded below={FOLD_DATES} label={text('last_filled_column')}>
                      {filled || text('not_yet')}
                    </RecordTableFolded>
                  </RecordTableFoldedLine>
                ) : null}
              </RecordTableCell>
              <RecordTableCell label={text('assigned')} hideBelow={FOLD_DATES}>
                {assigned}
              </RecordTableCell>
              <RecordTableCell label={text('status')}>
                <Badge tone={row.filled ? 'success' : partial ? 'warning' : 'danger'}>
                  {row.filled ? text('filled') : partial ? text('partial') : text('assess_pending')}
                </Badge>
              </RecordTableCell>
              <RecordTableCell label={text('last_filled_column')} hideBelow={FOLD_DATES}>
                {stamp ? (
                  <span className="tabular-nums">
                    {stamp[1]} <span className="block whitespace-nowrap text-xs text-muted-foreground">{stamp[2]}</span>
                  </span>
                ) : (
                  filled || text('not_yet')
                )}
              </RecordTableCell>
              <RecordTableCell label="">
                <RecordTableActions spacing="comfortable" wrap={canEdit}>
                  {canFill ? (
                    <Button
                      writes
                      type="button"
                      size="record"
                      variant="primary"
                      faceClassName={caseAction + ' min-w-20'}
                      icon={<Icon icon={PencilIcon} />}
                      aria-label={name(text('fill'))}
                      onClick={() => onFill(row)}
                    >
                      {text('fill')}
                    </Button>
                  ) : null}
                  {canEdit ? (
                    <>
                      <Square name={name(text('view'))} action={{ icon: <Icon icon={EyeIcon} />, tone: 'view', title: text('view'), onSelect: () => onView(row) }} />
                      <Square name={name(text('edit'))} action={{ writes: true, icon: <Icon icon={PencilIcon} />, tone: 'view', title: text('edit'), onSelect: () => onFill(row) }} />
                    </>
                  ) : canView ? (
                    <Square name={name(text('view'))} action={{ icon: <Icon icon={EyeIcon} />, tone: 'view', title: text('view'), onSelect: () => onView(row) }} />
                  ) : null}
                  {menuActions && !canDelete && !closed && (canFill || canView) && (
                    <span aria-hidden="true" className="hidden size-9 lg:block any-pointer-coarse:size-11" />
                  )}
                  {canDelete && menuActions ? (
                    <DropdownMenu
                      restoreFocus
                      appearance="physio"
                      align="end"
                      label={name(text('row_more'))}
                      trigger={
                        <Button
                          type="button"
                          size="record"
                          variant="ghost"
                          faceClassName={caseIconAction}
                          iconOnly
                          aria-label={name(text('row_more'))}
                          icon={<Icon icon={EllipsisIcon} />}
                        >
                          {text('row_more')}
                        </Button>
                      }
                    >
                      <DropdownMenuItem writes tone="danger" icon={<Icon icon={Trash2Icon} />} onSelect={() => onDelete(row)}>
                        {text('delete')}
                      </DropdownMenuItem>
                    </DropdownMenu>
                  ) : canDelete ? (
                    <Square name={name(text('delete'))} action={{ writes: true, icon: <Icon icon={Trash2Icon} />, tone: 'danger', title: text('delete'), onSelect: () => onDelete(row) }} />
                  ) : null}
                </RecordTableActions>
              </RecordTableCell>
            </RecordTableRow>
          );
        })}
      </RecordTable>
    </div>
  );
}
