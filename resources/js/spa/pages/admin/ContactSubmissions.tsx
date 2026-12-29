import { useTableView } from './useTableView';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { useListState } from '@/lib/admin/listState';
import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { DownloadIcon, EyeIcon, Icon, InboxIcon } from '@/components/common/icons';
import { FilterSelect } from '@/components/common/FilterSelect';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { StatGrid } from '@/components/common/StatCard';
import { Ltr } from '@/components/common/Ltr';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SettingsSection } from '@/components/common/SettingsSection';
import {
  useContactSubmissions,
  useDeleteContactSubmission,
  useExportContactSubmissions,
  useOpenContactSubmission,
  type ContactSubmissionDetail,
  type ContactSubmissionRow,
} from '../../lib/api/admin/contactSubmissions';
import type { Option } from '../../lib/api/types';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { statusTone } from '../../lib/admin/statusTone';
import { formatCount } from '@/lib/admin/format';

type EnquiryOption = Option;
type Row = ContactSubmissionRow;
type Detail = ContactSubmissionDetail;

const ENQUIRY_TYPES: EnquiryOption[] = [
  { value: 'request_access', get label() { return t('admin.contact_submissions.request_access'); } },
  { value: 'plans_and_pricing', get label() { return t('admin.contact_submissions.plans_and_pricing'); } },
  { value: 'account_help', get label() { return t('admin.contact_submissions.account_help'); } },
  { value: 'product_question', get label() { return t('admin.contact_submissions.product_question'); } },
  { value: 'privacy_or_security', get label() { return t('admin.contact_submissions.privacy_or_security'); } },
  { value: 'feedback', get label() { return t('admin.contact_submissions.feedback'); } },
  { value: 'waiting_list', get label() { return t('admin.contact_submissions.waiting_list'); } },
  { value: 'other', get label() { return t('admin.contact_submissions.other'); } },
];

export function ContactSubmissionsPage() {
  usePageMeta({ title: t('admin.contact_submissions.contact_submissions'), breadcrumbs: [{ url: null, label: t('admin.contact_submissions.contact_submissions') }] });

  const [search, setSearch] = useListState('search', '');
  const [enquiry, setEnquiry] = useListState('enquiry', 'all');
  const [datePreset, setDatePreset] = useListState('datePreset', 'all');
  const [appliedFrom, setAppliedFrom] = useListState('appliedFrom', '');
  const [appliedTo, setAppliedTo] = useListState('appliedTo', '');
  const [page, setPage] = useListState('page', 1);
  const [settledSearch, settleSearch] = useDebouncedValue(search, () => setPage(1));
  const [open, setOpen] = useState(false);
  const [viewing, setViewing] = useState<Detail | null>(null);
  const [confirmingDelete, setConfirmingDelete] = useState(false);

  const dateActive = datePreset !== 'all' && (datePreset !== 'custom' || (appliedFrom !== '' && appliedTo !== ''));
  const filtered = search.trim() !== '' || enquiry !== 'all' || dateActive;

  const list = useContactSubmissions({ search: settledSearch.trim(), enquiry, datePreset, dateFrom: appliedFrom, dateTo: appliedTo, page });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const enquiryTypes = list.data?.enquiry_types?.length ? list.data.enquiry_types : ENQUIRY_TYPES;
  const total = meta?.total ?? 0;

  const openSubmission = useOpenContactSubmission();
  const remove = useDeleteContactSubmission();
  const exporter = useExportContactSubmissions();
  const exporting = exporter.isPending;

  const view = (id: string) => openSubmission.mutate(id, {
    onSuccess: (detail) => { setViewing(detail); setOpen(true); },
  });
  const confirmDelete = (id: string) => remove.mutate(id, {
    onSuccess: () => { setConfirmingDelete(false); setOpen(false); setViewing(null); },
  });

  function selectPreset(value: string): void {
    setDatePreset(value);
    if (value === 'custom') {
      return;
    }
    setAppliedFrom('');
    setAppliedTo('');
    setPage(1);
  }

  function applyRange(range: { from: string; to: string }): void {
    setDatePreset('custom');
    setAppliedFrom(range.from);
    setAppliedTo(range.to);
    setPage(1);
  }

  function clearFilters(): void {
    setSearch('');
    settleSearch('');
    setEnquiry('all');
    setDatePreset('all');
    setAppliedFrom('');
    setAppliedTo('');
    setPage(1);
  }

  function closeDetails(): void {
    if (remove.isPending) {
      return;
    }
    setOpen(false);
    setViewing(null);
  }

  function exportCsv(): void {
    if (exporting) {
      return;
    }
    exporter.mutate({ search: search.trim(), enquiry, datePreset, dateFrom: appliedFrom, dateTo: appliedTo });
  }

  const actionsFor = (row: Row) => (
    <RowActions label={row.name} primary={{ label: t('admin.contact_submissions.view_details'), icon: <Icon icon={EyeIcon} />, onSelect: () => view(row.id) }} />
  );

  const columns: DataTableColumn<Row>[] = [
    { key: 'name', primary: true, header: t('admin.contact_submissions.contact'), render: (row) => <IdentityCell name={row.name} /> },
    {
      key: 'enquiry',
      header: t('admin.contact_submissions.enquiry'),
      render: (row) => <Badge tone={statusTone(row.enquiry_type_badge_variant)}>{row.enquiry_type}</Badge>,
    },
    { key: 'subject', header: t('admin.contact_submissions.subject'), truncate: true },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.contact_submissions.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('ContactSubmissions', columns);

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.contact_submissions.contact_submissions')}
        subtitle={t('admin.contact_submissions.review_enquiries_received_through_the_public_contact_form')}
        actions={
          <>
            {tableView.control}
            <Button type="button" variant="secondary" disabled={exporting} busy={exporting} busyLabel={t('admin.contact_submissions.queuing')} icon={<Icon icon={DownloadIcon} />} onClick={exportCsv}>{t('admin.contact_submissions.export_csv')}</Button>
          </>
        }
      />

      <StatGrid columns="auto">
        <AdminStatCard tone="primary" icon={<Icon icon={InboxIcon} />} label={t('admin.contact_submissions.submissions_stat')} value={formatCount(total)} loading={list.isPending} />
      </StatGrid>

      <FilterBar
        search={{ value: search, onChange: setSearch, placeholder: t('admin.contact_submissions.name_or_email') }}
        filters={
          <>
            <FilterSelect
              label={t('admin.contact_submissions.enquiry_type')}
              value={enquiry}
              options={[{ value: 'all', label: t('admin.contact_submissions.all_enquiry_types') }, ...enquiryTypes]}
              onChange={(value) => { setEnquiry(value); setPage(1); }}
            />
            <DateRangeFilter
              value={datePreset}
              options={[
                { value: 'all', label: t('admin.contact_submissions.all_time') },
                { value: 'last_7', label: t('admin.contact_submissions.last_7_days') },
                { value: 'last_30', label: t('admin.contact_submissions.last_30_days') },
                { value: 'last_90', label: t('admin.contact_submissions.last_90_days') },
                { value: 'custom', label: t('admin.contact_submissions.custom') },
              ]}
              onChange={selectPreset}
              range={{ from: appliedFrom, to: appliedTo }}
              onRange={applyRange}
              onClear={() => selectPreset('all')}
            />
          </>
        }
        appearance="admin"
        activeCount={(search.trim() !== '' ? 1 : 0) + (enquiry !== 'all' ? 1 : 0) + (dateActive ? 1 : 0)}
        active={filtered}
        onClear={clearFilters}
        busy={list.isFetching}
      />

      <DataTable
        columns={tableView.columns} density={tableView.density}
        rows={rows}
        rowKey={(row) => row.id}
        appearance="admin"
        onRowClick={(row) => view(row.id)}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && !list.data}
        onRetry={() => void list.refetch()}
        mobile={(row) => <ListRow title={row.name} meta={`${row.enquiry_type} · ${row.subject}`} actions={actionsFor(row)} />}
        pagination={meta && meta.last_page > 1 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage(Math.max(1, meta.current_page - 1)), onNext: () => setPage(meta.current_page + 1), label: t('admin.contact_submissions.submissions') } : undefined}
        empty={
          <EmptyState
            icon={InboxIcon}
            title={filtered ? t('admin.contact_submissions.no_submissions_match_your_filters') : t('admin.contact_submissions.no_contact_submissions_yet')}
            description={filtered ? t('admin.contact_submissions.try_adjusting_your_search_or_filters') : t('admin.contact_submissions.new_public_contact_enquiries_will_appear_here')}
          />
        }
      />

      <FormModal
        title={t('admin.contact_submissions.contact_submission_details')}
        subtitle={t('admin.contact_submissions.full_information_received_through_the_public_contact_form')}
        dialogId="contact-submission-details"
        open={open}
        locked={remove.isPending}
        onClose={closeDetails}
        size="wide"
        cancelLabel={t('admin.contact_submissions.close')}
      >
        {viewing ? (
          <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="flex flex-wrap items-center gap-2">
                <strong>{viewing.name}</strong>
                <Badge tone={statusTone(viewing.enquiry_type_badge_variant)}>{viewing.enquiry_type}</Badge>
              </span>
              <time dateTime={viewing.submitted_at}>{t('admin.contact_submissions.submitted')}{viewing.submitted_at}</time>
            </div>
            <SettingsSection title={t('admin.contact_submissions.contact')}>
              <DescriptionList
                columns={2}
                items={[
                  { label: t('admin.contact_submissions.email'), value: <a href={`mailto:${viewing.email}`}><Ltr>{viewing.email}</Ltr></a> },
                  { label: t('admin.contact_submissions.phone'), value: <Ltr>{viewing.phone}</Ltr> },
                ]}
              />
            </SettingsSection>
            <SettingsSection title={t('admin.contact_submissions.enquiry')}>
              <DescriptionList
                items={[
                  { label: t('admin.contact_submissions.subject'), value: viewing.subject },
                  { label: t('admin.contact_submissions.message'), value: viewing.message },
                ]}
              />
            </SettingsSection>
            <SettingsSection title={t('admin.contact_submissions.technical_details')}>
              <DescriptionList
                columns={2}
                items={[
                  { label: t('admin.contact_submissions.ip_address'), value: viewing.ip_address },
                  { label: t('admin.contact_submissions.user_agent'), value: viewing.user_agent },
                ]}
              />
            </SettingsSection>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Button variant="danger-outline" type="button" disabled={remove.isPending} onClick={() => setConfirmingDelete(true)}>{t('admin.contact_submissions.delete_submission')}</Button>
            </div>
          </div>
        ) : null}
      </FormModal>

      <ConfirmModal
        title={t('admin.contact_submissions.delete_submission_confirm')}
        dialogId="contact-submission-delete-confirm"
        open={confirmingDelete}
        locked={remove.isPending}
        onClose={() => setConfirmingDelete(false)}
        onConfirm={() => { if (viewing) confirmDelete(viewing.id); }}
        confirmLabel={t('admin.contact_submissions.delete_submission')}
        busy={remove.isPending}
        busyLabel={t('admin.contact_submissions.deleting')}
        variant="danger"
      >
        <Text>{t('admin.contact_submissions.delete_submission_confirm_body')}</Text>
      </ConfirmModal>
    </Page>
  );
}
