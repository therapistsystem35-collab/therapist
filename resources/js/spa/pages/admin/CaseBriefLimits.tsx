import { useState } from 'react';
import { Icon, PlusIcon, SparklesIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { SearchInput } from '@/components/common/SearchInput';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

type Row = {
  id: string;
  therapist_name: string;
  therapist_email: string;
  used: number;
  request_limit: number;
  status: string;
  status_label: string;
  min_limit: number;
};
type Option = { id: string; label: string };
type Payload = {
  data: {
    rows: Row[];
    eligible_therapists: Option[];
    default_limit: number;
    max_limit: number;
    filters: { has_active_filters: boolean };
  };
  meta: { current_page: number; last_page: number; per_page: number; total: number };
};

function firstError(error: unknown, key: string): string {
  if (!isAxiosError(error)) return '';
  const value = error.response?.data?.errors?.[key];
  return Array.isArray(value) ? String(value[0]) : '';
}

function messageOf(error: unknown, fallback: string): string {
  if (!isAxiosError(error)) return fallback;
  const data = error.response?.data;
  const first = data?.errors ? Object.values(data.errors).flat()[0] : null;
  return typeof first === 'string' ? first : typeof data?.message === 'string' ? data.message : fallback;
}

export function CaseBriefLimitsPage() {
  usePageMeta({ title: 'AI Brief Limits', breadcrumbs: [{ url: null, label: 'AI Brief Limits' }] });
  const queryClient = useQueryClient();
  const [draftSearch, setDraftSearch] = useState('');
  const [draftStatus, setDraftStatus] = useState('all');
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [therapistId, setTherapistId] = useState('');
  const [requestLimit, setRequestLimit] = useState('');
  const [editing, setEditing] = useState<Row | null>(null);
  const [editLimit, setEditLimit] = useState('');
  const [toggling, setToggling] = useState<Row | null>(null);

  const query = useQuery({
    queryKey: queryKeys.admin.aiBriefLimits({ search, status, page }),
    queryFn: async () => (await api.get<Payload>('/admin/ai-brief-limits', { params: { search, status, page } })).data,
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: queryKeys.admin.aiBriefLimits({ search: '', status: 'all', page: 1 }).slice(0, 2) });
  const rows = query.data?.data.rows ?? [];
  const meta = query.data?.meta;
  const maxLimit = query.data?.data.max_limit ?? 500;
  const filtered = query.data?.data.filters.has_active_filters ?? (search !== '' || status !== 'all');
  const total = meta?.total ?? 0;

  const openCreate = () => {
    setTherapistId('');
    setRequestLimit(String(query.data?.data.default_limit ?? 40));
    setCreateOpen(true);
  };

  const create = useMutation({
    mutationFn: async () => (await api.post('/admin/ai-brief-limits', { therapist_id: therapistId, request_limit: Number(requestLimit) })).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Case brief access added.', status: 'success' });
      setCreateOpen(false);
      setPage(1);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not add access', body: messageOf(error, 'Please correct the errors and try again.'), status: 'danger' }),
  });

  const update = useMutation({
    mutationFn: async () => (await api.put(`/admin/ai-brief-limits/${editing?.id}`, { request_limit: Number(editLimit) })).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Request limit updated.', status: 'success' });
      setEditing(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not update the limit', body: messageOf(error, 'Please correct the errors and try again.'), status: 'danger' }),
  });

  const toggle = useMutation({
    mutationFn: async (id: string) => (await api.post(`/admin/ai-brief-limits/${id}/toggle`)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Case brief access updated.', status: 'success' });
      setToggling(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not change access', body: messageOf(error, 'That limit could not be found.'), status: 'danger' }),
  });

  const apply = () => {
    setSearch(draftSearch.trim());
    setStatus(draftStatus);
    setPage(1);
  };

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'therapist',
      header: 'Therapist',
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-1">
          <span>{row.therapist_name}</span>
          <span>{row.therapist_email}</span>
        </span>
      ),
    },
    { key: 'usage', header: 'Usage', render: (row) => `${row.used} / ${row.request_limit}` },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <Badge tone={row.status === 'active' ? 'success' : 'neutral'}>{row.status_label}</Badge>,
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <span className="flex items-center gap-2">
          <Button type="button" variant="secondary" size="sm" onClick={() => { setEditing(row); setEditLimit(String(row.request_limit)); }}>{t('admin.case_brief_limits.edit')}</Button>
          <Button type="button" variant="secondary" size="sm" onClick={() => setToggling(row)}>{row.status === 'active' ? 'Deactivate' : 'Activate'}</Button>
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.case_brief_limits.ai_brief_limits')}
        subtitle="Grant case brief access, set a request limit, and turn it on or off per therapist."
        actions={
          <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.case_brief_limits.add_access')}</Button>
        }
      />

      <Toolbar
        search={<SearchInput value={draftSearch} placeholder={t('admin.case_brief_limits.therapist_name_or_email')} onChange={setDraftSearch} onSubmit={apply} />}
        filters={
          <>
            <FilterSelect
              label={t('admin.case_brief_limits.status')}
              value={draftStatus}
              options={[
                { value: 'all', label: 'All statuses' },
                { value: 'active', label: 'Active' },
                { value: 'inactive', label: 'Inactive' },
              ]}
              onChange={setDraftStatus}
            />
            <Button type="button" variant="primary" onClick={apply}>{t('admin.case_brief_limits.apply')}</Button>
            {(search !== '' || status !== 'all') ? (
              <Button type="button" variant="secondary" onClick={() => { setDraftSearch(''); setDraftStatus('all'); setSearch(''); setStatus('all'); setPage(1); }}>{t('admin.case_brief_limits.clear')}</Button>
            ) : null}
          </>
        }
      />

      <p aria-live="polite">
        {total.toLocaleString('en-US')} {total === 1 ? 'therapist' : 'therapists'}{filtered ? ' with active filters' : ''}
      </p>

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={query.isFetching}
        empty={
          <EmptyState
            title={filtered ? 'No therapists match your filters' : 'No case brief access yet'}
            description={filtered ? 'Try a different name or clear the status filter.' : 'Add a therapist to give them the sidebar meter and case brief button.'}
            icon={SparklesIcon}
            actions={filtered ? undefined : (
              <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.case_brief_limits.add_access')}</Button>
            )}
          />
        }
      />

      {meta ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasPrev={meta.current_page > 1}
          hasMore={meta.current_page < meta.last_page}
          onPrev={() => setPage((current) => Math.max(1, current - 1))}
          onNext={() => setPage((current) => current + 1)}
          label={t('admin.case_brief_limits.therapists')}
          busy={query.isFetching}
        />
      ) : null}

      <FormModal
        title={t('admin.case_brief_limits.add_case_brief_access')}
        subtitle="Choose a therapist and how many case brief requests they can use."
        dialogId="create-brief-limit-modal"
        open={createOpen}
        locked={create.isPending}
        busy={create.isPending}
        busyLabel="Adding…"
        submitLabel="Add access"
        onClose={() => { if (!create.isPending) setCreateOpen(false); }}
        onSubmit={() => create.mutate()}
      >
        <div className="grid gap-3 md:grid-cols-2">
          <Field id="cbl-clinician" label={t('admin.case_brief_limits.therapist')} required error={firstError(create.error, 'therapist_id')}>
            <Select id="cbl-clinician" invalid={firstError(create.error, 'therapist_id') !== ''} required value={therapistId} onChange={(event) => setTherapistId(event.target.value)}>
              <option value="">{t('admin.case_brief_limits.select_a_therapist')}</option>
              {(query.data?.data.eligible_therapists ?? []).map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
            </Select>
          </Field>
          <Field id="cbl-limit" label={t('admin.case_brief_limits.request_limit')} required error={firstError(create.error, 'request_limit')}>
            <Input id="cbl-limit" type="number" inputMode="numeric" min={1} max={maxLimit} step={1} required invalid={firstError(create.error, 'request_limit') !== ''} value={requestLimit} onChange={(event) => setRequestLimit(event.target.value)} />
          </Field>
        </div>
      </FormModal>

      <FormModal
        title={t('admin.case_brief_limits.update_request_limit')}
        subtitle="The new limit cannot be below requests already used."
        dialogId="edit-brief-limit-modal"
        open={editing !== null}
        locked={update.isPending}
        busy={update.isPending}
        busyLabel="Saving…"
        submitLabel="Save changes"
        onClose={() => { if (!update.isPending) setEditing(null); }}
        onSubmit={() => update.mutate()}
      >
        <div className="flex flex-col gap-3">
          <p>{editing?.therapist_name}</p>
          <Field id="ebl-limit" label={t('admin.case_brief_limits.request_limit')} required hint={`Cannot be below the ${editing?.min_limit ?? 1} requests already used.`} error={firstError(update.error, 'request_limit')}>
            <Input id="ebl-limit" type="number" inputMode="numeric" min={editing?.min_limit ?? 1} max={maxLimit} step={1} required invalid={firstError(update.error, 'request_limit') !== ''} value={editLimit} onChange={(event) => setEditLimit(event.target.value)} />
          </Field>
        </div>
      </FormModal>

      <ConfirmModal
        title={t('admin.case_brief_limits.change_access')}
        dialogId="toggle-brief-limit-modal"
        open={toggling !== null}
        locked={toggle.isPending}
        onClose={() => { if (!toggle.isPending) setToggling(null); }}
        onConfirm={() => toggling && toggle.mutate(toggling.id)}
        confirmLabel="Confirm"
        busy={toggle.isPending}
        busyLabel="Saving…"
        confirmDisabled={toggle.isPending}
      >
        <p>
          {toggling?.status === 'active'
            ? `Deactivate case brief access for ${toggling.therapist_name}? The sidebar meter and case brief button will hide.`
            : `Activate case brief access for ${toggling?.therapist_name}?`}
        </p>
      </ConfirmModal>
    </Page>
  );
}
