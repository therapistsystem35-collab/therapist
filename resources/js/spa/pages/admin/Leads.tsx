import { useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Checkbox } from '@/components/common/Checkbox';
import { DataTable, type DataTableColumn, type DataTableKey } from '@/components/common/DataTable';
import { DatePicker } from '@/components/common/DatePicker';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { IdentityCell } from '@/components/common/IdentityCell';
import { RowActions } from '@/components/common/RowActions';
import { Select } from '@/components/common/Select';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { Text } from '@/components/common/Text';
import { DownloadIcon, Icon, PencilIcon, PhoneOutgoingIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import {
  useBulkDeleteLeads,
  useBulkUpdateLeads,
  useCreateLead,
  useDeleteLead,
  useExportLeads,
  useLeads,
  useUpdateLead,
  useUpdateLeadFollowUp,
  useUpdateLeadStatus,
  type Lead,
  type LeadFilters,
} from '../../lib/api/admin/leads';
import { useFormModal } from '../../lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { statusTone } from '../../lib/admin/statusTone';
import { Ltr } from '@/components/common/Ltr';
import { LeadDrawer } from './LeadDrawer';
import { emptyLead, fieldsOf, LeadForm } from './LeadForm';
import { LeadImport } from './LeadImport';

type Row = Lead;

const FIRST_PAGE: LeadFilters = {
  search: '',
  status: 'all',
  source: 'all',
  type: 'all',
  region: 'all',
  batch: 'all',
  contact: 'all',
  overdue: false,
  newThisWeek: false,
  sort: '',
  direction: 'asc',
  perPage: 25,
  page: 1,
};


function initialsOf(name: string): string {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0].toUpperCase()).join('');
}

function summaryOf(total: number, search: string, filtered: boolean): string {
  return `${total.toLocaleString('en-US')} ${total === 1 ? 'lead' : 'leads'}${search.trim() !== '' ? ` matching “${search.trim()}”` : ''}${filtered ? ' with active filters' : ''}`;
}

/** The one contact a row shows: the phone, else the Instagram handle, else the email. */
function contactOf(row: Row): string {
  if (row.phone_display !== '') return row.phone_display;
  if (row.instagram_handle !== '') return `@${row.instagram_handle}`;
  return row.email;
}

const withAll = (label: string, options: { value: string; label: string }[]) => [{ value: 'all', label }, ...options];

export function LeadsPage() {
  usePageMeta({ title: t('admin.leads.leads'), breadcrumbs: [{ url: null, label: t('admin.leads.leads') }] });
  const [filters, setFilters] = useState<LeadFilters>(FIRST_PAGE);
  const [selected, setSelected] = useState<DataTableKey[]>([]);
  const [deleting, setDeleting] = useState<Row | null>(null);
  const [deletingSelected, setDeletingSelected] = useState(false);
  const [viewingId, setViewingId] = useState<string | null>(null);

  const query = useLeads({ ...filters, search: filters.search.trim() });
  const create = useFormModal(useCreateLead(), { empty: emptyLead, variables: (fields) => fields, onSaved: () => setFilters((current) => ({ ...current, page: 1 })) });
  const edit = useFormModal(useUpdateLead(), {
    empty: emptyLead,
    variables: (fields, lead: Lead | null) => ({ ...fields, id: lead?.id ?? '' }),
  });
  const bulk = useFormModal(useBulkUpdateLeads(), {
    empty: () => ({ status: '', change_follow_up: false, follow_up_date: '' }),
    variables: (fields) => ({
      ids: selected.map(String),
      status: fields.status || undefined,
      change_follow_up: fields.change_follow_up,
      follow_up_date: fields.change_follow_up ? fields.follow_up_date || null : undefined,
    }),
    onSaved: () => setSelected([]),
  });
  const clearFollowUp = useBulkUpdateLeads();
  const remove = useDeleteLead();
  const removeSelected = useBulkDeleteLeads();
  const exportSelected = useExportLeads();
  const setStatus = useUpdateLeadStatus();
  const setFollowUp = useUpdateLeadFollowUp();

  const rows = query.data?.data.rows ?? [];
  const meta = query.data?.meta;
  const options = query.data?.data;
  const stats = options?.stats;
  const statusOptions = options?.status_options ?? [];
  const sourceOptions = options?.source_options ?? [];
  const typeOptions = options?.type_options ?? [];
  const countries = options?.phone_countries ?? [];
  const localFiltered = filters.search !== '' || filters.status !== 'all' || filters.source !== 'all' || filters.type !== 'all' || filters.region !== 'all'
    || filters.batch !== 'all' || filters.contact !== 'all' || filters.overdue || filters.newThisWeek;
  const filtered = options?.filters.has_active_filters ?? localFiltered;
  const total = meta?.total ?? 0;
  const viewing = viewingId === null ? null : rows.find((row) => row.id === viewingId) ?? null;
  const moreCount = [filters.type, filters.region, filters.batch, filters.contact].filter((value) => value !== 'all').length
    + (filters.newThisWeek ? 1 : 0)
    + (filters.sort !== '' ? 1 : 0);
  const number = (value: number | undefined) => (value ?? 0).toLocaleString('en-US');

  // Every filter applies at once, starts again at page one and drops the selection (it was made on other rows).
  const refilter = (change: Partial<LeadFilters>) => {
    setFilters((current) => ({ ...current, ...change, page: 1 }));
    setSelected([]);
  };
  const clear = () => refilter({ ...FIRST_PAGE, sort: filters.sort, direction: filters.direction, perPage: filters.perPage });

  const openCreate = () => create.openWith();

  const confirmDelete = (id: string) => remove.mutate(id, {
    onSuccess: () => {
      setDeleting(null);
      setViewingId(null);
      setFilters((current) => ({ ...current, page: 1 }));
    },
  });

  const confirmDeleteSelected = () => removeSelected.mutate(selected.map(String), {
    onSuccess: () => {
      setDeletingSelected(false);
      setSelected([]);
      setFilters((current) => ({ ...current, page: 1 }));
    },
  });

  const actionsFor = (row: Row) => (
    <RowActions
      label={row.name}
      primary={{ label: t('admin.leads.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => edit.openWith(fieldsOf(row), row) }}
      items={[{ label: t('admin.leads.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setDeleting(row) }]}
    />
  );

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'name',
      header: t('admin.leads.name'),
      render: (row) => (
        <IdentityCell
          name={row.name}
          subtitle={[row.type_label, row.city || row.region, row.source_label].filter(Boolean).join(' · ')}
          initials={initialsOf(row.name)}
        />
      ),
    },
    { key: 'contact', header: t('admin.leads.contact'), render: (row) => <Text as="span"><Ltr>{contactOf(row)}</Ltr></Text> },
    {
      key: 'status',
      header: t('admin.leads.status'),
      render: (row) => (
        <Cluster>
          <Select aria-label={`${t('admin.leads.status')}: ${row.name}`} value={row.status} onChange={(event) => setStatus.mutate({ id: row.id, status: event.target.value })}>
            {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </Select>
          <Badge tone={statusTone(row.badge)}>{row.status_label}</Badge>
        </Cluster>
      ),
    },
    {
      key: 'follow_up',
      header: t('admin.leads.follow_up'),
      render: (row) => (
        <Cluster>
          <DatePicker aria-label={`${t('admin.leads.follow_up_date')}: ${row.name}`} value={row.follow_up_date} onChange={(date) => setFollowUp.mutate({ id: row.id, date })} />
          {row.overdue ? <Badge tone="danger">{t('admin.leads.overdue')}</Badge> : null}
        </Cluster>
      ),
    },
    {
      key: 'followers',
      header: t('admin.leads.followers'),
      numeric: true,
      hideBelow: 'xl',
      render: (row) => (row.followers === null ? '—' : row.followers.toLocaleString('en-US')),
    },
    {
      key: 'notes',
      header: t('admin.leads.notes'),
      hideBelow: 'lg',
      render: (row) => (row.notes_preview ? <Text as="span" title={row.notes}>{row.notes_preview}</Text> : '—'),
    },
    {
      key: 'actions',
      header: <Text as="span" size="caption">{t('admin.leads.actions')}</Text>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.leads.leads')}
        subtitle={t('admin.leads.track_therapists_to_follow_up_about_subscribing')}
        actions={
          <Cluster>
            <LeadImport onImported={() => refilter({})} />
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.leads.add_lead')}</Button>
          </Cluster>
        }
      />

      <SummaryStrip
        label={t('admin.leads.pipeline_summary')}
        loading={query.isPending}
        items={[
          {
            label: t('admin.leads.leads'),
            value: number(stats?.total),
            selected: !filters.overdue && !filters.newThisWeek && filters.status === 'all',
            onSelect: () => refilter({ status: 'all', overdue: false, newThisWeek: false }),
          },
          {
            label: t('admin.leads.new_this_week'),
            value: number(stats?.new_this_week),
            selected: filters.newThisWeek,
            onSelect: () => refilter({ newThisWeek: !filters.newThisWeek, overdue: false, status: 'all' }),
          },
          {
            label: t('admin.leads.contacted'),
            value: number(stats?.contacted),
            selected: filters.status === 'contacted',
            onSelect: () => refilter({ status: filters.status === 'contacted' ? 'all' : 'contacted', overdue: false, newThisWeek: false }),
          },
          {
            label: t('admin.leads.interested'),
            value: number(stats?.interested),
            selected: filters.status === 'interested',
            onSelect: () => refilter({ status: filters.status === 'interested' ? 'all' : 'interested', overdue: false, newThisWeek: false }),
          },
          {
            label: t('admin.leads.subscribed'),
            value: number(stats?.subscribed),
            selected: filters.status === 'subscribed',
            onSelect: () => refilter({ status: filters.status === 'subscribed' ? 'all' : 'subscribed', overdue: false, newThisWeek: false }),
          },
          {
            label: t('admin.leads.overdue'),
            value: number(stats?.overdue),
            selected: filters.overdue,
            onSelect: () => refilter({ overdue: !filters.overdue, newThisWeek: false, status: 'all' }),
          },
        ]}
      />
      <p className="sr-only" aria-live="polite">{summaryOf(total, filters.search, filtered)}</p>

      <FilterBar
        search={{ value: filters.search, onChange: (value) => refilter({ search: value }), placeholder: t('admin.leads.search_placeholder'), debounceMs: 300 }}
        filters={
          <>
            <FilterSelect label={t('admin.leads.status')} value={filters.status} options={withAll(t('admin.leads.all_statuses'), statusOptions)} onChange={(value) => refilter({ status: value })} />
            <FilterSelect label={t('admin.leads.source')} value={filters.source} options={withAll(t('admin.leads.all_sources'), sourceOptions)} onChange={(value) => refilter({ source: value })} />
            <Checkbox id="leads-overdue" checked={filters.overdue} onCheckedChange={(checked) => refilter({ overdue: checked })} label={t('admin.leads.overdue_only')} />
          </>
        }
        more={
          <Stack gap="3">
            <FilterSelect label={t('admin.leads.type')} value={filters.type} options={withAll(t('admin.leads.all_types'), typeOptions)} onChange={(value) => refilter({ type: value })} />
            <FilterSelect label={t('admin.leads.region')} value={filters.region} options={withAll(t('admin.leads.all_regions'), options?.region_options ?? [])} onChange={(value) => refilter({ region: value })} />
            <FilterSelect label={t('admin.leads.import_batch')} value={filters.batch} options={withAll(t('admin.leads.all_batches'), options?.batch_options ?? [])} onChange={(value) => refilter({ batch: value })} />
            <FilterSelect label={t('admin.leads.contact_method')} value={filters.contact} options={withAll(t('admin.leads.any_contact'), options?.contact_options ?? [])} onChange={(value) => refilter({ contact: value })} />
            <Checkbox id="leads-new-this-week" checked={filters.newThisWeek} onCheckedChange={(checked) => refilter({ newThisWeek: checked })} label={t('admin.leads.new_this_week_only')} />
            <FilterSelect
              label={t('admin.leads.sort_by')}
              value={filters.sort}
              options={[
                { value: '', label: t('admin.leads.default_order') },
                { value: 'name', label: t('admin.leads.sort_name') },
                { value: 'followers', label: t('admin.leads.sort_followers') },
                { value: 'found_at', label: t('admin.leads.sort_found_at') },
                { value: 'follow_up_date', label: t('admin.leads.sort_follow_up_date') },
                { value: 'status', label: t('admin.leads.sort_status') },
              ]}
              onChange={(value) => refilter({ sort: value })}
            />
            <FilterSelect
              label={t('admin.leads.direction')}
              value={filters.direction}
              options={[{ value: 'asc', label: t('admin.leads.ascending') }, { value: 'desc', label: t('admin.leads.descending') }]}
              onChange={(value) => refilter({ direction: value })}
            />
            <FilterSelect
              label={t('admin.leads.per_page')}
              value={String(filters.perPage)}
              options={(options?.per_page_options ?? [25, 50, 100]).map((size) => ({ value: String(size), label: String(size) }))}
              onChange={(value) => refilter({ perPage: Number(value) })}
            />
          </Stack>
        }
        moreCount={moreCount}
        active={filtered}
        onClear={clear}
        busy={query.isFetching}
      />

      {selected.length > 0 ? (
        <Cluster>
          <Text as="span" weight="medium" role="status">{t('admin.leads.selected_count', { count: selected.length })}</Text>
          <Button variant="secondary" type="button" onClick={() => bulk.openWith()}>{t('admin.leads.update_selected')}</Button>
          <Button
            variant="secondary"
            type="button"
            busy={clearFollowUp.isPending}
            busyLabel={t('admin.leads.saving')}
            onClick={() => clearFollowUp.mutate({ ids: selected.map(String), change_follow_up: true, follow_up_date: null }, { onSuccess: () => setSelected([]) })}
          >
            {t('admin.leads.clear_follow_up')}
          </Button>
          <Button
            variant="secondary"
            type="button"
            icon={<Icon icon={DownloadIcon} />}
            busy={exportSelected.isPending}
            busyLabel={t('admin.leads.generating')}
            onClick={() => exportSelected.mutate(selected.map(String))}
          >
            {t('admin.leads.export_xlsx')}
          </Button>
          <Button variant="danger" type="button" icon={<Icon icon={Trash2Icon} />} onClick={() => setDeletingSelected(true)}>{t('admin.leads.delete_selected')}</Button>
          <Button variant="ghost" type="button" onClick={() => setSelected([])}>{t('admin.leads.deselect_all')}</Button>
        </Cluster>
      ) : null}

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={query.isPending}
        refetching={query.isFetching && !query.isPending}
        error={query.isError}
        onRetry={() => void query.refetch()}
        onRowClick={(row) => setViewingId(row.id)}
        selection={{ selected, onChange: setSelected, rowLabel: (row) => row.name }}
        pagination={meta ? {
          page: meta.current_page,
          lastPage: meta.last_page,
          total: meta.total,
          perPage: meta.per_page,
          onPage: (page) => setFilters((current) => ({ ...current, page })),
          label: t('admin.leads.leads_2'),
        } : undefined}
        empty={
          <EmptyState
            icon={PhoneOutgoingIcon}
            title={filtered ? t('admin.leads.no_leads_match_your_filters') : t('admin.leads.nothing_here_yet')}
            description={filtered
              ? t('admin.leads.try_adjusting_your_filters_or_clear_them_to')
              : t('admin.leads.add_therapists_you_have_talked_to_or_have')}
            action={filtered ? undefined : (
              <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.leads.add_your_first_lead')}</Button>
            )}
          />
        }
      />

      <LeadDrawer
        lead={viewing}
        onClose={() => setViewingId(null)}
        onEdit={(lead) => edit.openWith(fieldsOf(lead), lead)}
        onDelete={setDeleting}
      />

      <FormModal
        title={t('admin.leads.add_lead')}
        subtitle={t('admin.leads.track_a_therapist_you_have_spoken_to_or')}
        dialogId="create-lead-modal"
        busyLabel={t('admin.leads.adding')}
        submitLabel={t('admin.leads.add_lead')}
        {...create.modal}
      >
        <LeadForm fields={create.fields} set={create.set} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} typeOptions={typeOptions} errors={create.errors} idPrefix="cl" />
      </FormModal>

      <FormModal
        title={t('admin.leads.edit_lead')}
        subtitle={t('admin.leads.update_contact_details_status_and_follow_up_information')}
        dialogId="edit-lead-modal"
        busyLabel={t('admin.leads.saving')}
        submitLabel={t('admin.leads.save_changes')}
        {...edit.modal}
      >
        <LeadForm fields={edit.fields} set={edit.set} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} typeOptions={typeOptions} errors={edit.errors} idPrefix="el" phoneAsInput />
      </FormModal>

      <FormModal
        title={t('admin.leads.update_selected')}
        subtitle={t('admin.leads.selected_count', { count: selected.length })}
        dialogId="bulk-leads-modal"
        busyLabel={t('admin.leads.saving')}
        submitLabel={t('admin.leads.apply')}
        {...bulk.modal}
      >
        <Stack gap="4">
          <Field id="bl-status" label={t('admin.leads.status')} optional error={bulk.errors.ids ?? bulk.errors.status}>
            <Select id="bl-status" name="status" value={bulk.fields.status} onChange={(event) => bulk.set({ status: event.target.value })}>
              <option value="">{t('admin.leads.keep_current_status')}</option>
              {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </Select>
          </Field>
          <Checkbox id="bl-change-follow-up" checked={bulk.fields.change_follow_up} onCheckedChange={(checked) => bulk.set({ change_follow_up: checked })} label={t('admin.leads.change_follow_up_date')} />
          <Field id="bl-follow-up" label={t('admin.leads.follow_up_date')} hint={t('admin.leads.leave_empty_to_clear')} error={bulk.errors.follow_up_date}>
            <DatePicker id="bl-follow-up" name="follow_up_date" disabled={!bulk.fields.change_follow_up} invalid={bulk.errors.follow_up_date !== undefined} value={bulk.fields.follow_up_date} onChange={(value) => bulk.set({ follow_up_date: value })} />
          </Field>
        </Stack>
      </FormModal>

      <ConfirmModal
        title={t('admin.leads.delete_lead')}
        subtitle={t('admin.leads.remove_this_outreach_record_permanently')}
        dialogId="delete-lead-modal"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setDeleting(null); }}
        onConfirm={() => deleting && confirmDelete(deleting.id)}
        confirmLabel={t('admin.leads.delete_lead_2')}
        busy={remove.isPending}
        busyLabel={t('admin.leads.deleting')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <Stack gap="2">
          <Text>{t('admin.leads.are_you_sure_you_want_to_delete')}<strong>{deleting?.name || t('admin.leads.this_lead')}</strong>?</Text>
          <Text>{t('admin.leads.this_only_removes_the_lead_record_it_does')}</Text>
        </Stack>
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.leads.delete_selected_leads')}
        subtitle={t('admin.leads.remove_these_outreach_records_permanently')}
        dialogId="delete-selected-leads-modal"
        open={deletingSelected}
        locked={removeSelected.isPending}
        onClose={() => { if (!removeSelected.isPending) setDeletingSelected(false); }}
        onConfirm={confirmDeleteSelected}
        confirmLabel={t('admin.leads.delete_n_leads', { count: selected.length })}
        busy={removeSelected.isPending}
        busyLabel={t('admin.leads.deleting')}
        confirmDisabled={removeSelected.isPending}
        variant="danger"
      >
        <Text>{t('admin.leads.delete_selected_body', { count: selected.length })}</Text>
      </ConfirmModal>
    </Page>
  );
}
