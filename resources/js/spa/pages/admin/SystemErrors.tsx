import { useTableView } from './useTableView';
import { useListState } from '@/lib/admin/listState';
import { useState } from 'react';
import { EyeIcon, Icon, TriangleAlertIcon, Trash2Icon } from '@/components/common/icons';
import { MoreActionsMenu } from '@/components/common/admin/MoreActionsMenu';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { Text } from '@/components/common/Text';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { CodeBlock } from '@/components/common/CodeBlock';
import { Cluster } from '@/components/common/layout/layout';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { errorTypeStatus } from '@/lib/admin/statusTone';
import { formatCount, formatDateTime, toDate } from '@/lib/admin/format';
import { useClearSystemErrors, useDeleteSystemError, useSystemErrors, type SystemErrorRow as ErrorRow } from '../../lib/api/admin/system';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const CLEAR_WORD = 'CLEAR';

/** The recorder writes "[event.name]" on the first line, then the exception line, then the context as JSON. */
const EVENT_TAG = /^\[([^\]\n]+)\]/;
const NOT_A_MESSAGE = /^[{}[\]"]/;

/** The event name the error was recorded under ("csp.violation"), or '' when the trace carries none. */
function eventOf(row: ErrorRow): string {
  return EVENT_TAG.exec(row.message_stack_trace.trimStart())?.[1] ?? '';
}

/** The one-line message of an error: the exception line, never the JSON context (that stays in the details). */
function messageOf(row: ErrorRow): string {
  const lines = row.message_stack_trace.split('\n').map((line) => line.trim()).filter((line) => line !== '');
  const event = eventOf(row);
  const body = event !== '' ? lines.slice(1) : lines;

  return body.find((line) => !NOT_A_MESSAGE.test(line)) ?? (event !== '' ? event : row.preview);
}

/** The server sends the time as a "2026-11-21 19:53:00" string; a value that does not parse is shown as sent. */
function whenOf(row: ErrorRow): string {
  return toDate(row.datetime_full) === null ? row.datetime_full : formatDateTime(row.datetime_full);
}

export function SystemErrorsPage() {
  usePageMeta({ title: t('admin.system_errors.system_errors'), breadcrumbs: [{ url: null, label: t('admin.system_errors.system_errors') }] });

  const [search, setSearch] = useListState('search', '');
  const [page, setPage] = useListState('page', 1);
  const [viewing, setViewing] = useState<ErrorRow | null>(null);
  const [pendingDelete, setPendingDelete] = useState<ErrorRow | null>(null);
  const [clearOpen, setClearOpen] = useState(false);

  const list = useSystemErrors({ search: search.trim(), page });

  const serverPage = list.data?.meta.current_page;
  if (serverPage !== undefined && serverPage !== page && !list.isPlaceholderData) {
    setPage(serverPage);
  }

  const remove = useDeleteSystemError();
  const clearAll = useClearSystemErrors();

  const deleteError = (id: string) => remove.mutate(id, {
    onSuccess: () => {
      setPendingDelete(null);
      setViewing((current) => (current?.id === id ? null : current));
    },
  });

  const clearErrors = () => clearAll.mutate(undefined, {
    onSuccess: () => {
      setClearOpen(false);
      setViewing(null);
      setPage(1);
    },
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const total = meta?.total ?? 0;
  const filtered = search.trim() !== '';

  const actionsFor = (row: ErrorRow) => (
    <RowActions
      appearance="admin"
      label={whenOf(row)}
      primary={{ label: t('admin.system_errors.view'), icon: <Icon icon={EyeIcon} />, onSelect: () => setViewing(row) }}
      items={[{ label: t('admin.system_errors.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setPendingDelete(row) }]}
    />
  );

  const columns: DataTableColumn<ErrorRow>[] = [
    { key: 'datetime_full', header: t('admin.system_errors.when'), render: (row) => <span title={row.datetime_full}>{whenOf(row)}</span> },
    { key: 'type', header: t('admin.system_errors.type'), render: (row) => <StatusBadge status={errorTypeStatus(eventOf(row))} /> },
    { key: 'user', header: t('admin.system_errors.user'), truncate: true },
    { key: 'url_preview', header: t('admin.system_errors.url'), truncate: true, titleOf: (row) => row.url },
    { key: 'message', header: t('admin.system_errors.message'), primary: true, wrap: true, render: (row) => <Text clamp title={messageOf(row)}>{messageOf(row)}</Text> },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.system_errors.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('SystemErrors', columns, 'xl');

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.system_errors.system_errors')}
        subtitle={t('admin.system_errors.operational_exceptions_and_failure_events_persisted_in_the')}
        actions={
          <>
            {tableView.control}
            <MoreActionsMenu
              items={[{ label: t('admin.system_errors.clear_all_errors_action'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', disabled: total === 0, onSelect: () => setClearOpen(true) }]}
            />
          </>
        }
      />

      <FilterBar
        appearance="admin"
        activeCount={filtered ? 1 : 0}
        search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.system_errors.search_message_or_url'), debounceMs: 300 }}
        active={filtered}
        onClear={() => { setSearch(''); setPage(1); }}
        busy={list.isFetching}
      />

      <DataTable
        appearance="admin"
        columns={tableView.columns} density={tableView.density}
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        mobileBelow="xl"
        mobile={(row) => (
          <ListRow
            title={<Text clamp breakAll title={messageOf(row)}>{messageOf(row)}</Text>}
            meta={<Text as="span" size="inherit" tone="inherit" block breakAll>{`${whenOf(row)} · ${row.user} · ${row.url_preview}`}</Text>}
            status={<StatusBadge status={errorTypeStatus(eventOf(row))} />}
            actions={actionsFor(row)}
          />
        )}
        pagination={meta && meta.last_page > 1 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage(Math.max(1, meta.current_page - 1)), onNext: () => setPage(meta.current_page + 1), label: t('admin.system_errors.errors') } : undefined}
        empty={
          <EmptyState
            appearance="admin"
            title={filtered ? t('admin.system_errors.no_matching_system_errors') : t('admin.system_errors.no_system_errors_recorded_yet')}
            description={filtered ? t('admin.system_errors.try_a_different_search_term') : t('admin.system_errors.uncaught_exceptions_and_operational_failures_will_appear_here')}
            icon={TriangleAlertIcon}
          />
        }
      />

      <FormModal
        title={t('admin.system_errors.error_details')}
        subtitle={t('admin.system_errors.full_exception_message_and_stack_trace_for_this')}
        dialogId="ops-fault-view"
        open={viewing !== null}
        onClose={() => { if (!remove.isPending) setViewing(null); }}
        cancelLabel={t('admin.system_errors.close')}
      >
        {viewing ? (
          <div className="flex flex-col gap-4">
            <DescriptionList
              items={[
                { label: t('admin.system_errors.date_time'), value: whenOf(viewing) },
                { label: t('admin.system_errors.type'), value: <StatusBadge status={errorTypeStatus(eventOf(viewing))} /> },
                { label: t('admin.system_errors.url'), value: viewing.url },
                { label: t('admin.system_errors.user'), value: viewing.user },
              ]}
            />
            <CodeBlock label={t('admin.system_errors.message_stack_trace')}>{viewing.message_stack_trace}</CodeBlock>
            <Cluster>
              <Button type="button" variant="danger-outline" onClick={() => setPendingDelete(viewing)}>{t('admin.system_errors.delete')}</Button>
            </Cluster>
          </div>
        ) : null}
      </FormModal>

      <ConfirmModal title={t('admin.system_errors.delete_this_error')} dialogId="ops-fault-delete" variant="danger" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} onConfirm={() => pendingDelete && deleteError(pendingDelete.id)} confirmLabel={t('admin.system_errors.delete')} busy={remove.isPending} busyLabel={t('admin.system_errors.deleting')} confirmDisabled={remove.isPending || pendingDelete === null}>
        <p>{t('admin.system_errors.remove_this_system_error_record_this_cannot')}</p>
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.system_errors.clear_all_errors')}
        dialogId="ops-fault-clear-all"
        variant="danger"
        open={clearOpen}
        locked={clearAll.isPending}
        onClose={() => { if (!clearAll.isPending) setClearOpen(false); }}
        onConfirm={clearErrors}
        confirmLabel={t('admin.system_errors.clear_all_errors_action')}
        busy={clearAll.isPending}
        busyLabel={t('admin.system_errors.clearing')}
        confirmDisabled={clearAll.isPending}
        impact={<Text weight="medium">{t('admin.system_errors.clear_impact', { count: formatCount(total) })}</Text>}
        requireText={{ word: CLEAR_WORD, prompt: t('admin.system_errors.type_word_prompt', { word: CLEAR_WORD }), label: t('admin.system_errors.type_word_label', { word: CLEAR_WORD }) }}
      >
        <p>{t('admin.system_errors.delete_every_system_error_record_scheduled')}</p>
      </ConfirmModal>
    </Page>
  );
}
