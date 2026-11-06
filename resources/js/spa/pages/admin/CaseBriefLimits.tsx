import { ErrorState } from '@/components/common/ErrorState';
import { useState } from 'react';
import { Icon, PlusIcon, SparklesIcon } from '@/components/common/icons';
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
import {
  useCaseBriefLimits,
  useCreateCaseBriefLimit,
  useToggleCaseBriefLimit,
  useUpdateCaseBriefLimit,
  type CaseBriefLimit,
} from '../../lib/api/admin/caseBriefLimits';
import { useFormModal } from '../../lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type Row = CaseBriefLimit;

export function CaseBriefLimitsPage() {
  usePageMeta({ title: t('admin.case_brief_limits.ai_brief_limits'), breadcrumbs: [{ url: null, label: t('admin.case_brief_limits.ai_brief_limits') }] });
  const [draftSearch, setDraftSearch] = useState('');
  const [draftStatus, setDraftStatus] = useState('all');
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);
  const [toggling, setToggling] = useState<Row | null>(null);

  const query = useCaseBriefLimits({ search, status, page });
  const create = useFormModal(useCreateCaseBriefLimit(), {
    empty: () => ({ therapist_id: '', request_limit: '' }),
    variables: (fields) => fields,
    onSaved: () => setPage(1),
  });
  const edit = useFormModal(useUpdateCaseBriefLimit(), {
    empty: () => ({ request_limit: '' }),
    variables: (fields, row: Row | null) => ({ id: row?.id ?? '', request_limit: fields.request_limit }),
  });
  const toggle = useToggleCaseBriefLimit();
  const rows = query.data?.data.rows ?? [];
  const meta = query.data?.meta;
  const maxLimit = query.data?.data.max_limit ?? 500;
  const filtered = query.data?.data.filters.has_active_filters ?? (search !== '' || status !== 'all');
  const total = meta?.total ?? 0;

  const openCreate = () => create.openWith({ therapist_id: '', request_limit: String(query.data?.data.default_limit ?? 40) });

  const apply = () => {
    setSearch(draftSearch.trim());
    setStatus(draftStatus);
    setPage(1);
  };

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'therapist',
      header: t('admin.case_brief_limits.therapist'),
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-1">
          <span>{row.therapist_name}</span>
          <span>{row.therapist_email}</span>
        </span>
      ),
    },
    { key: 'usage', header: t('admin.case_brief_limits.usage'), render: (row) => `${row.used} / ${row.request_limit}` },
    {
      key: 'status',
      header: t('admin.case_brief_limits.status'),
      render: (row) => <Badge tone={row.status === 'active' ? 'success' : 'neutral'}>{row.status_label}</Badge>,
    },
    {
      key: 'actions',
      header: t('admin.case_brief_limits.actions'),
      render: (row) => (
        <span className="flex items-center gap-2">
          <Button type="button" variant="secondary" size="sm" onClick={() => edit.openWith({ request_limit: String(row.request_limit) }, row)}>{t('admin.case_brief_limits.edit')}</Button>
          <Button type="button" variant="secondary" size="sm" onClick={() => setToggling(row)}>{row.status === 'active' ? t('admin.case_brief_limits.deactivate') : t('admin.case_brief_limits.activate')}</Button>
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.case_brief_limits.ai_brief_limits')}
        subtitle={t('admin.case_brief_limits.grant_case_brief_access_set_a_request_limit')}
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
                { value: 'all', label: t('admin.case_brief_limits.all_statuses') },
                { value: 'active', label: t('admin.case_brief_limits.active') },
                { value: 'inactive', label: t('admin.case_brief_limits.inactive') },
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
        {total.toLocaleString('en-US')} {total === 1 ? 'therapist' : 'therapists'}{filtered ? t('admin.case_brief_limits.with_active_filters') : ''}
      </p>

      {query.isError && query.data === undefined ? (
        <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={query.isFetching}
          empty={
            <EmptyState
              title={filtered ? t('admin.case_brief_limits.no_therapists_match_your_filters') : t('admin.case_brief_limits.no_case_brief_access_yet')}
              description={filtered ? t('admin.case_brief_limits.try_a_different_name_or_clear_the_status') : t('admin.case_brief_limits.add_a_therapist_to_give_them_the_sidebar')}
              icon={SparklesIcon}
              actions={filtered ? undefined : (
                <Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.case_brief_limits.add_access')}</Button>
              )}
            />
          }
        />
      )}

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
        subtitle={t('admin.case_brief_limits.choose_a_therapist_and_how_many_case_brief')}
        dialogId="create-brief-limit-modal"
        busyLabel={t('admin.case_brief_limits.adding')}
        submitLabel={t('admin.case_brief_limits.add_access')}
        {...create.modal}
      >
        <div className="grid gap-3 md:grid-cols-2">
          <Field id="cbl-clinician" label={t('admin.case_brief_limits.therapist')} required error={create.errors.therapist_id}>
            <Select id="cbl-clinician" invalid={create.errors.therapist_id !== undefined} required value={create.fields.therapist_id} onChange={(event) => create.set({ therapist_id: event.target.value })}>
              <option value="">{t('admin.case_brief_limits.select_a_therapist')}</option>
              {(query.data?.data.eligible_therapists ?? []).map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
            </Select>
          </Field>
          <Field id="cbl-limit" label={t('admin.case_brief_limits.request_limit')} required error={create.errors.request_limit}>
            <Input id="cbl-limit" type="number" inputMode="numeric" min={1} max={maxLimit} step={1} required invalid={create.errors.request_limit !== undefined} value={create.fields.request_limit} onChange={(event) => create.set({ request_limit: event.target.value })} />
          </Field>
        </div>
      </FormModal>

      <FormModal
        title={t('admin.case_brief_limits.update_request_limit')}
        subtitle={t('admin.case_brief_limits.the_new_limit_cannot_be_below_requests_already')}
        dialogId="edit-brief-limit-modal"
        busyLabel={t('admin.case_brief_limits.saving')}
        submitLabel={t('admin.case_brief_limits.save_changes')}
        {...edit.modal}
      >
        <div className="flex flex-col gap-3">
          <p>{edit.target?.therapist_name}</p>
          <Field id="ebl-limit" label={t('admin.case_brief_limits.request_limit')} required hint={t('admin.case_brief_limits.cannot_be_below_the_value_requests_already_used', { value: edit.target?.min_limit ?? 1 })} error={edit.errors.request_limit}>
            <Input id="ebl-limit" type="number" inputMode="numeric" min={edit.target?.min_limit ?? 1} max={maxLimit} step={1} required invalid={edit.errors.request_limit !== undefined} value={edit.fields.request_limit} onChange={(event) => edit.set({ request_limit: event.target.value })} />
          </Field>
        </div>
      </FormModal>

      <ConfirmModal
        title={t('admin.case_brief_limits.change_access')}
        dialogId="toggle-brief-limit-modal"
        open={toggling !== null}
        locked={toggle.isPending}
        onClose={() => { if (!toggle.isPending) setToggling(null); }}
        onConfirm={() => toggling && toggle.mutate(toggling, { onSuccess: () => setToggling(null) })}
        confirmLabel={t('admin.case_brief_limits.confirm')}
        busy={toggle.isPending}
        busyLabel={t('admin.case_brief_limits.saving')}
        confirmDisabled={toggle.isPending}
      >
        <p>
          {toggling?.status === 'active'
            ? t('admin.case_brief_limits.deactivate_case_brief_access_for_therapist_name_the', { therapist_name: toggling.therapist_name })
            : t('admin.case_brief_limits.activate_case_brief_access_for_therapist_name', { therapist_name: toggling?.therapist_name ?? '' })}
        </p>
      </ConfirmModal>
    </Page>
  );
}
