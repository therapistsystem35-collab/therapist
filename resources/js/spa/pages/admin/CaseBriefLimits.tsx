import { formatCount } from '@/lib/admin/format';
import { useListState } from '@/lib/admin/listState';
import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { Icon, PencilIcon, PlusIcon, SparklesIcon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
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
  const [search, setSearch] = useListState('search', '');
  const [status, setStatus] = useListState('status', 'all');
  const [page, setPage] = useListState('page', 1);
  const [toggling, setToggling] = useState<Row | null>(null);

  const query = useCaseBriefLimits({ search: search.trim(), status, page });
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

  // Every filter applies at once, and a new filter starts again at page one.
  const clear = () => {
    setSearch('');
    setStatus('all');
    setPage(1);
  };

  const actionsFor = (row: Row) => (
    <RowActions
      appearance="admin"
      label={row.therapist_name}
      primary={{ label: t('admin.case_brief_limits.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => edit.openWith({ request_limit: String(row.request_limit) }, row) }}
      items={[{ label: row.status === 'active' ? t('admin.case_brief_limits.deactivate') : t('admin.case_brief_limits.activate'), onSelect: () => setToggling(row) }]}
    />
  );

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'therapist',
      primary: true,
      header: t('admin.case_brief_limits.therapist'),
      render: (row) => <IdentityCell name={row.therapist_name} subtitle={row.therapist_email} />,
    },
    { key: 'usage', header: t('admin.case_brief_limits.usage'), numeric: true, render: (row) => `${row.used} / ${row.request_limit}` },
    {
      key: 'status',
      header: t('admin.case_brief_limits.status'),
      render: (row) => <StatusBadge status={row.status} label={row.status_label} />,
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.case_brief_limits.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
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

      <div aria-live="polite">
        <Text tone="muted">
          {query.isPending ? '' : `${t(total === 1 ? 'admin.case_brief_limits.count_therapist' : 'admin.case_brief_limits.count_therapists', { count: formatCount(total) })}${filtered ? t('admin.case_brief_limits.with_active_filters') : ''}`}
        </Text>
      </div>

      <FilterBar
        appearance="admin"
        activeCount={(search.trim() !== '' ? 1 : 0) + (status !== 'all' ? 1 : 0)}
        search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.case_brief_limits.therapist_name_or_email'), debounceMs: 300 }}
        filters={
          <FilterSelect
            label={t('admin.case_brief_limits.status')}
            value={status}
            options={[
              { value: 'all', label: t('admin.case_brief_limits.all_statuses') },
              { value: 'active', label: t('admin.case_brief_limits.active') },
              { value: 'inactive', label: t('admin.case_brief_limits.inactive') },
            ]}
            onChange={(value) => { setStatus(value); setPage(1); }}
          />
        }
        active={filtered}
        onClear={clear}
        busy={query.isFetching}
      />

      <DataTable
        appearance="admin"
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={query.isPending}
        refetching={query.isFetching && !query.isPending}
        error={query.isError && query.data === undefined}
        onRetry={() => void query.refetch()}
        mobile={(row) => <ListRow title={row.therapist_name} meta={`${row.used} / ${row.request_limit}`} status={<StatusBadge status={row.status} label={row.status_label} />} actions={actionsFor(row)} />}
        pagination={meta && rows.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.case_brief_limits.therapists') } : undefined}
        empty={
          <EmptyState
            appearance="admin"
            size="compact"
            title={filtered ? t('admin.case_brief_limits.no_therapists_match_your_filters') : t('admin.case_brief_limits.no_case_brief_access_yet')}
            description={filtered ? t('admin.case_brief_limits.try_a_different_name_or_clear_the_status') : t('admin.case_brief_limits.add_a_therapist_to_give_them_the_sidebar')}
            icon={SparklesIcon}
            action={filtered ? undefined : (
              <Button type="button" variant="secondary" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.case_brief_limits.add_access')}</Button>
            )}
          />
        }
      />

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
          <Text>{edit.target?.therapist_name}</Text>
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
        confirmLabel={toggling?.status === 'active' ? t('admin.case_brief_limits.deactivate') : t('admin.case_brief_limits.activate')}
        busy={toggle.isPending}
        busyLabel={t('admin.case_brief_limits.saving')}
        confirmDisabled={toggle.isPending}
      >
        <Text>
          {toggling?.status === 'active'
            ? t('admin.case_brief_limits.deactivate_case_brief_access_for_therapist_name_the', { therapist_name: toggling.therapist_name })
            : t('admin.case_brief_limits.activate_case_brief_access_for_therapist_name', { therapist_name: toggling?.therapist_name ?? '' })}
        </Text>
      </ConfirmModal>
    </Page>
  );
}
