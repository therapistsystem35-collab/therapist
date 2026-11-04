import { useEffect, useState } from 'react';
import axios, { isAxiosError } from 'axios';
import { DownloadIcon, Icon, InboxIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FilterSelect } from '@/components/common/FilterSelect';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { SearchInput } from '@/components/common/SearchInput';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
import { clientToast, toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type EnquiryOption = { value: string; label: string };

type Row = {
  id: string;
  name: string;
  enquiry_type: string;
  enquiry_type_badge_variant: string;
  subject: string;
};

type Detail = Row & {
  email: string;
  phone: string;
  message: string;
  ip_address: string;
  user_agent: string;
  submitted_at: string;
};

type ListPayload = {
  data: Row[];
  meta: { total: number; per_page: number; current_page: number; last_page: number; from: number | null; to: number | null };
  enquiry_types: EnquiryOption[];
};

const ENQUIRY_TYPES: EnquiryOption[] = [
  { value: 'request_access', label: 'Request access' },
  { value: 'plans_and_pricing', label: 'Plans and pricing' },
  { value: 'account_help', label: 'Account help' },
  { value: 'product_question', label: 'Product question' },
  { value: 'privacy_or_security', label: 'Privacy or security' },
  { value: 'feedback', label: 'Feedback' },
  { value: 'waiting_list', label: 'Waiting list' },
  { value: 'other', label: 'Other' },
];

function badgeTone(variant: string): BadgeTone {
  if (variant === 'success') return 'success';
  if (variant === 'warning') return 'warning';
  if (variant === 'danger') return 'danger';
  return 'neutral';
}

export function ContactSubmissionsPage() {
  usePageMeta({ title: 'Contact Submissions', breadcrumbs: [{ url: null, label: 'Contact Submissions' }] });

  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [enquiry, setEnquiry] = useState('all');
  const [datePreset, setDatePreset] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);
  const [viewing, setViewing] = useState<Detail | null>(null);
  const [confirmingDelete, setConfirmingDelete] = useState(false);
  const [exporting, setExporting] = useState(false);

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

  const dateActive = datePreset !== 'all' && (datePreset !== 'custom' || (appliedFrom !== '' && appliedTo !== ''));
  const filtered = debounced !== '' || enquiry !== 'all' || dateActive;

  const list = useQuery({
    queryKey: queryKeys.admin.contactSubmissions({
      search: debounced,
      enquiry,
      datePreset,
      dateFrom: appliedFrom,
      dateTo: appliedTo,
      page,
    }),
    queryFn: async () => (await api.get<ListPayload>('/admin/contact-submissions', {
      params: {
        page,
        search: debounced || undefined,
        enquiry_type: enquiry,
        date_preset: datePreset,
        date_from: datePreset === 'custom' ? appliedFrom || undefined : undefined,
        date_to: datePreset === 'custom' ? appliedTo || undefined : undefined,
      },
    })).data,
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const enquiryTypes = list.data?.enquiry_types?.length ? list.data.enquiry_types : ENQUIRY_TYPES;
  const total = meta?.total ?? 0;

  const view = useMutation({
    mutationFn: async (id: string) => (await api.get<{ data: Detail }>(`/admin/contact-submissions/${encodeURIComponent(id)}`)).data.data,
    onSuccess: async (detail) => {
      setViewing(detail);
      setOpen(true);
      await queryClient.invalidateQueries({ queryKey: queryKeys.admin.contactSubmissionsUnviewed });
    },
    onError: () => {
      toast({ title: 'Contact submission not found', status: 'danger' });
    },
  });

  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`/admin/contact-submissions/${encodeURIComponent(id)}`),
    onSuccess: async () => {
      toast({ title: 'Contact submission deleted', status: 'success' });
      setConfirmingDelete(false);
      setOpen(false);
      setViewing(null);
      await queryClient.invalidateQueries({ queryKey: ['admin', 'contact-submissions'] });
      await queryClient.invalidateQueries({ queryKey: queryKeys.admin.contactSubmissionsUnviewed });
    },
    onError: () => {
      toast({ title: 'Could not delete this submission', status: 'danger' });
    },
  });

  function selectPreset(value: string): void {
    setDatePreset(value);
    if (value === 'custom') {
      return;
    }
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    setPage(1);
  }

  function applyRange(): void {
    const issue = customDateRangeIssue(dateFrom, dateTo);
    if (dateFrom.trim() === '' && dateTo.trim() === '') {
      return;
    }
    if (issue !== null) {
      setDateFrom('');
      setDateTo('');
      toast({
        title: issue === 'incomplete' ? customDateRangeCopy.incompleteTitle : customDateRangeCopy.invertedTitle,
        body: issue === 'incomplete' ? customDateRangeCopy.incomplete : customDateRangeCopy.inverted,
        status: 'danger',
      });
      return;
    }
    setDatePreset('custom');
    setAppliedFrom(dateFrom);
    setAppliedTo(dateTo);
    setPage(1);
  }

  function clearFilters(): void {
    setSearch('');
    setDebounced('');
    setEnquiry('all');
    setDatePreset('all');
    setDateFrom('');
    setDateTo('');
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

  async function exportCsv(): Promise<void> {
    if (exporting) {
      return;
    }
    setExporting(true);
    const fields: Record<string, string> = {};
    if (debounced !== '') {
      fields.search = debounced;
    }
    if (datePreset !== 'all') {
      fields.date_preset = datePreset;
    }
    if (datePreset === 'custom' && appliedFrom !== '') {
      fields.date_from = appliedFrom;
    }
    if (datePreset === 'custom' && appliedTo !== '') {
      fields.date_to = appliedTo;
    }
    if (enquiry !== 'all') {
      fields.enquiry_type = enquiry;
    }
    clientToast('Export CSV queued', "We'll add a Download notification to your bell menu when it's ready.", 'pending');
    try {
      const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
      const response = await axios.post<{ status?: string; title?: string; body?: string }>(
        '/admin-dashboard/exports/contact-submissions',
        fields,
        {
          withCredentials: true,
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': token,
          },
        },
      );
      if (response.data.status === 'already_in_progress') {
        clientToast(response.data.title || 'Export already in progress', response.data.body || '', 'pending');
      }
    } catch (error) {
      const data = isAxiosError(error) ? error.response?.data as { title?: string; body?: string } | undefined : undefined;
      clientToast(data?.title || 'Export failed', data?.body || 'Please try again.');
    } finally {
      setExporting(false);
    }
  }

  const columns: DataTableColumn<Row>[] = [
    { key: 'name', header: 'Contact', render: (row) => <strong>{row.name}</strong> },
    {
      key: 'enquiry',
      header: 'Enquiry',
      render: (row) => <Badge tone={badgeTone(row.enquiry_type_badge_variant)}>{row.enquiry_type}</Badge>,
    },
    { key: 'subject', header: 'Subject' },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <Button type="button" variant="secondary" size="sm" aria-label={`View details for ${row.name}`} onClick={() => view.mutate(row.id)}>{t('admin.contact_submissions.view_details')}</Button>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.contact_submissions.contact_submissions')}
        subtitle="Review enquiries received through the public contact form."
        actions={
          <Button type="button" variant="secondary" disabled={exporting} busy={exporting} busyLabel="Queuing…" icon={<Icon icon={DownloadIcon} />} onClick={() => void exportCsv()}>{t('admin.contact_submissions.export_csv')}</Button>
        }
      />

      <Toolbar
        search={<SearchInput value={search} placeholder={t('admin.contact_submissions.name_or_email')} onChange={setSearch} />}
        filters={
          <>
            <FilterSelect
              label={t('admin.contact_submissions.enquiry_type')}
              value={enquiry}
              options={[{ value: 'all', label: 'All enquiry types' }, ...enquiryTypes]}
              onChange={(value) => { setEnquiry(value); setPage(1); }}
            />
            <PeriodPicker
              value={datePreset === 'all' ? 'all' : datePreset}
              options={[
                { value: 'all', label: 'All time' },
                { value: 'last_7', label: 'Last 7 days' },
                { value: 'last_30', label: 'Last 30 days' },
                { value: 'last_90', label: 'Last 90 days' },
                { value: 'custom', label: 'Custom' },
              ]}
              onChange={selectPreset}
              custom={(
                <div className="flex flex-wrap items-center gap-2">
                  <DatePicker value={dateFrom} aria-label={t('admin.contact_submissions.from_date')} onChange={(value) => setDateFrom(value)} />
                  <span>{t('admin.contact_submissions.to')}</span>
                  <DatePicker value={dateTo} aria-label={t('admin.contact_submissions.to_date')} onChange={(value) => setDateTo(value)} />
                  <Button type="button" variant="secondary" disabled={dateFrom === '' || dateTo === ''} onClick={applyRange}>{t('admin.contact_submissions.apply')}</Button>
                  <Button type="button" variant="secondary" onClick={() => selectPreset('all')}>{t('admin.contact_submissions.clear_dates')}</Button>
                </div>
              )}
            />
            {filtered ? <Button type="button" variant="secondary" onClick={clearFilters}>{t('admin.contact_submissions.clear_filters')}</Button> : null}
          </>
        }
      />

      <p aria-live="polite">
        {total.toLocaleString('en-US')} {total === 1 ? 'submission' : 'submissions'}
        {debounced !== '' ? <>{t('admin.contact_submissions.matching')}{debounced}”</> : null}
        {(enquiry !== 'all' || dateActive) ? ' with active filters' : null}
      </p>

      {list.isError && !list.data ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={list.isPending || list.isFetching}
          empty={
            <EmptyState
              icon={InboxIcon}
              title={filtered ? 'No submissions match your filters' : 'No contact submissions yet'}
              description={filtered ? 'Try adjusting your search or filters.' : 'New public contact enquiries will appear here.'}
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
          label={t('admin.contact_submissions.submissions')}
          busy={list.isFetching}
        />
      ) : null}

      <FormModal
        title={t('admin.contact_submissions.contact_submission_details')}
        subtitle="Full information received through the public contact form."
        dialogId="contact-submission-details"
        open={open}
        locked={remove.isPending}
        onClose={closeDetails}
        size="wide"
        cancelLabel="Close"
      >
        {viewing ? (
          <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="flex flex-wrap items-center gap-2">
                <strong>{viewing.name}</strong>
                <Badge tone={badgeTone(viewing.enquiry_type_badge_variant)}>{viewing.enquiry_type}</Badge>
              </span>
              <time dateTime={viewing.submitted_at}>{t('admin.contact_submissions.submitted')}{viewing.submitted_at}</time>
            </div>
            <SettingsSection title={t('admin.contact_submissions.contact')}>
              <DescriptionList
                columns={2}
                items={[
                  { label: 'Email', value: <a href={`mailto:${viewing.email}`}>{viewing.email}</a> },
                  { label: 'Phone', value: viewing.phone },
                ]}
              />
            </SettingsSection>
            <SettingsSection title={t('admin.contact_submissions.enquiry')}>
              <DescriptionList
                items={[
                  { label: 'Subject', value: viewing.subject },
                  { label: 'Message', value: viewing.message },
                ]}
              />
            </SettingsSection>
            <SettingsSection title={t('admin.contact_submissions.technical_details')}>
              <DescriptionList
                columns={2}
                items={[
                  { label: 'IP address', value: viewing.ip_address },
                  { label: 'User agent', value: viewing.user_agent },
                ]}
              />
            </SettingsSection>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Button variant="danger" type="button" disabled={remove.isPending} onClick={() => setConfirmingDelete(true)}>{t('admin.contact_submissions.delete_submission')}</Button>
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
        onConfirm={() => { if (viewing) remove.mutate(viewing.id); }}
        confirmLabel={t('admin.contact_submissions.delete_submission')}
        busy={remove.isPending}
        busyLabel={t('admin.contact_submissions.deleting')}
        variant="danger"
      >
        <p>{t('admin.contact_submissions.delete_submission_confirm_body')}</p>
      </ConfirmModal>
    </Page>
  );
}
