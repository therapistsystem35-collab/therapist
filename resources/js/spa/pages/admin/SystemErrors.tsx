import { useEffect, useState } from 'react';
import { TriangleAlertIcon } from '@/components/common/icons';
import { SearchInput } from '@/components/common/SearchInput';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { useClearSystemErrors, useDeleteSystemError, useSystemErrors, type SystemErrorRow as ErrorRow } from '../../lib/api/admin/system';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

export function SystemErrorsPage() {
  usePageMeta({ title: t('admin.system_errors.system_errors'), breadcrumbs: [{ url: null, label: t('admin.system_errors.system_errors') }] });

  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [page, setPage] = useState(1);
  const [viewing, setViewing] = useState<ErrorRow | null>(null);
  const [pendingDelete, setPendingDelete] = useState<ErrorRow | null>(null);
  const [clearOpen, setClearOpen] = useState(false);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const next = search.trim();
      setDebounced((current) => {
        if (current !== next) {
          setPage(1);
        }
        return next;
      });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  const list = useSystemErrors({ search: debounced, page });

  const serverPage = list.data?.meta.current_page;
  if (serverPage !== undefined && serverPage !== page) {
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
  const filtered = debounced !== '';

  const columns: DataTableColumn<ErrorRow>[] = [
    { key: 'datetime_full', header: t('admin.system_errors.when') },
    { key: 'user', header: t('admin.system_errors.user') },
    { key: 'url_preview', header: t('admin.system_errors.url') },
    { key: 'preview', header: t('admin.system_errors.preview') },
    {
      key: 'actions',
      header: t('admin.system_errors.actions'),
      render: (row) => (
        <span className="flex items-center gap-2">
          <Button type="button" variant="secondary" size="sm" aria-label={t('admin.system_errors.view_error_datetime_full', { datetime_full: row.datetime_full })} onClick={() => setViewing(row)}>{t('admin.system_errors.view')}</Button>
          <Button type="button" variant="danger" size="sm" aria-label={t('admin.system_errors.delete_error_datetime_full', { datetime_full: row.datetime_full })} onClick={() => setPendingDelete(row)}>{t('admin.system_errors.delete')}</Button>
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.system_errors.system_errors')}
        subtitle={t('admin.system_errors.operational_exceptions_and_failure_events_persisted_in_the')}
        actions={
          <Button type="button" variant="danger" disabled={(meta?.total ?? 0) === 0} onClick={() => setClearOpen(true)}>{t('admin.system_errors.clear_all')}</Button>
        }
      />

      <Toolbar search={<SearchInput value={search} placeholder={t('admin.system_errors.search_message_or_url')} onChange={setSearch} />} />

      {list.isError && list.data === undefined ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={list.isPending || list.isFetching}
          empty={
            <EmptyState
              title={filtered ? t('admin.system_errors.no_matching_system_errors') : t('admin.system_errors.no_system_errors_recorded_yet')}
              description={filtered ? t('admin.system_errors.try_a_different_search_term') : t('admin.system_errors.uncaught_exceptions_and_operational_failures_will_appear_here')}
              icon={TriangleAlertIcon}
            />
          }
        />
      )}

      {meta && meta.last_page > 1 ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasMore={meta.current_page < meta.last_page}
          hasPrev={meta.current_page > 1}
          onNext={() => setPage(meta.current_page + 1)}
          onPrev={() => setPage(Math.max(1, meta.current_page - 1))}
          label={t('admin.system_errors.errors')}
          busy={list.isFetching}
        />
      ) : null}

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
                { label: t('admin.system_errors.date_time'), value: viewing.datetime_full },
                { label: t('admin.system_errors.url'), value: viewing.url },
                { label: t('admin.system_errors.user'), value: viewing.user },
              ]}
            />
            <div className="flex flex-col gap-1">
              <span>{t('admin.system_errors.message_stack_trace')}</span>
              <pre>{viewing.message_stack_trace}</pre>
            </div>
            <Button type="button" variant="danger" onClick={() => setPendingDelete(viewing)}>{t('admin.system_errors.delete')}</Button>
          </div>
        ) : null}
      </FormModal>

      <ConfirmModal title={t('admin.system_errors.delete_this_error')} dialogId="ops-fault-delete" variant="alert" open={pendingDelete !== null} locked={remove.isPending} onClose={() => { if (!remove.isPending) setPendingDelete(null); }} onConfirm={() => pendingDelete && deleteError(pendingDelete.id)} confirmLabel={t('admin.system_errors.delete')} busy={remove.isPending} busyLabel={t('admin.system_errors.deleting')} confirmDisabled={remove.isPending || pendingDelete === null}>
        <p>{t('admin.system_errors.remove_this_system_error_record_this_cannot')}</p>
      </ConfirmModal>

      <ConfirmModal title={t('admin.system_errors.clear_all_errors')} dialogId="ops-fault-clear-all" variant="alert" open={clearOpen} locked={clearAll.isPending} onClose={() => { if (!clearAll.isPending) setClearOpen(false); }} onConfirm={clearErrors} confirmLabel={t('admin.system_errors.clear_all')} busy={clearAll.isPending} busyLabel={t('admin.system_errors.clearing')} confirmDisabled={clearAll.isPending}>
        <p>{t('admin.system_errors.delete_every_system_error_record_scheduled')}</p>
      </ConfirmModal>
    </Page>
  );
}
