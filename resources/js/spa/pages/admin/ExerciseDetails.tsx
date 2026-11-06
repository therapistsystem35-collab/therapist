import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { HeartIcon, Icon, SearchIcon, SquarePenIcon, Trash2Icon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { FilterSelect } from '@/components/common/FilterSelect';
import { SearchInput } from '@/components/common/SearchInput';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import type { ExerciseAttachment } from '../../lib/api/shared/exerciseAttachments';
import { ExerciseAttachments } from '../shared/exercises/ExerciseAttachments';
import { ExerciseForm, type ExerciseFields, type ExerciseOptions } from './ExerciseForm';
import { t } from '@/lib/i18n/t';

type Detail = {
  id: string;
  name: string;
  is_active: boolean;
  is_default: boolean;
  can_delete: boolean;
  body_area: string;
  difficulety_klevel: string;
  target_munscle: string;
  equipment_needed: string;
  desc: string;
  instructions: string;
  video_url: string;
  created_at: string | null;
  updated_at: string | null;
  documents_count: number;
  documents: ExerciseAttachment[];
  edit: ExerciseFields;
  options: ExerciseOptions;
};
type UsageRow = { therapist_name: string; date: string | null };
type Usage = {
  rows: UsageRow[];
  pagination: { current_page: number; last_page: number; from: number; to: number; total: number; capped: boolean };
  stats: { total: number; unique_sessions: number; unique_patients: number };
  therapist_filter_options: Array<{ id: string; label: string }>;
};

export function ExerciseDetailsPage() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const id = params.get('exercise') ?? '';
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [search, setSearch] = useState('');
  const [therapist, setTherapist] = useState('');
  const [page, setPage] = useState(1);

  const detail = useQuery({
    queryKey: queryKeys.admin.exercise(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: Detail }>(`/admin/exercises/${encodeURIComponent(id)}`)).data.data,
  });
  const usage = useQuery({
    queryKey: queryKeys.admin.exerciseUsage(id, page, search, therapist),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: Usage }>(`/admin/exercises/${encodeURIComponent(id)}/usage`, { params: { page, search, therapist_id: therapist } })).data.data,
  });
  const row = detail.data;
  usePageMeta({
    title: row?.name || t('admin.exercise_details.exercise_details'),
    breadcrumbs: [{ url: '/admin-dashboard/exercises', label: t('admin.exercise_details.exercises') }, { url: null, label: row?.name || t('admin.exercise_details.exercise') }],
  });

  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.exercise(id) });
  const remove = useMutation({
    mutationFn: async () => api.delete(`/admin/exercises/${encodeURIComponent(id)}`),
    onSuccess: () => { toast({ title: t('admin.exercise_details.exercise_deleted'), status: 'success' }); navigate('/admin-dashboard/exercises'); },
    onError: (error) => toast({ title: axiosMessage(error) || t('admin.exercise_details.cannot_delete_exercise'), status: 'danger' }),
  });

  if (id === '') return <Page><p>{t('admin.exercise_details.exercise_not_found')}</p></Page>;
  const filteredUsage = search !== '' || therapist !== '';

  const usageColumns: DataTableColumn<UsageRow>[] = [
    { key: 'therapist', header: t('admin.exercise_details.therapist'), render: (item) => item.therapist_name },
    { key: 'date', header: t('admin.exercise_details.date'), render: (item) => item.date || '—' },
  ];

  return (
    <Page>
      <DetailHeader
        title={row?.name ?? t('admin.exercise_details.exercise')}
        meta={t('admin.exercise_details.review_classification_library_status_and_session_usage_for')}
        badges={row ? (
          <>
            <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('admin.exercise_details.active') : t('admin.exercise_details.inactive')}</Badge>
            <Badge tone="neutral">{row.is_default ? t('admin.exercise_details.default_library') : t('admin.exercise_details.custom')}</Badge>
          </>
        ) : null}
        actions={row ? (
          <span className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => setEditing(true)}>{t('admin.exercise_details.edit')}</Button>
            <Button type="button" variant="danger" icon={<Icon icon={Trash2Icon} />} disabled={!row.can_delete} title={row.can_delete ? t('admin.exercise_details.delete_this_exercise') : t('admin.exercise_details.cannot_delete_this_exercise_is_used_in_one')} onClick={() => row.can_delete && setDeleting(true)}>{t('admin.exercise_details.delete')}</Button>
          </span>
        ) : null}
      />

      {row ? (
        <div className="flex flex-col gap-4">
          <div className="grid gap-4 md:grid-cols-2">
            <Card title={t('admin.exercise_details.classification')}>
              <DescriptionList
                items={[
                  { label: t('admin.exercise_details.body_area'), value: row.body_area || '—' },
                  { label: t('admin.exercise_details.difficulty'), value: row.difficulety_klevel || '—' },
                  { label: t('admin.exercise_details.target_muscle'), value: row.target_munscle || '—' },
                  { label: t('admin.exercise_details.equipment'), value: row.equipment_needed || '—' },
                ]}
              />
            </Card>
            <Card title={t('admin.exercise_details.library_status')}>
              <DescriptionList
                items={[
                  { label: t('admin.exercise_details.status'), value: row.is_active ? 'Active — available for assignment' : 'Inactive — hidden from active use' },
                  { label: t('admin.exercise_details.library_type'), value: row.is_default ? 'Default (built-in stock entry)' : 'Custom entry' },
                  { label: t('admin.exercise_details.attachments'), value: String(row.documents_count) },
                ]}
              />
            </Card>
          </div>

          <Card title={t('admin.exercise_details.description')}><p>{row.desc || '—'}</p></Card>
          <Card title={t('admin.exercise_details.instructions')}><pre>{row.instructions || '—'}</pre></Card>
          <Card title={t('admin.exercise_details.video')}>
            {row.video_url ? <a href={row.video_url} target="_blank" rel="noopener noreferrer">{row.video_url}</a> : <p>—</p>}
          </Card>
          <Card title={t('admin.exercise_details.audit')}>
            <DescriptionList
              columns={2}
              items={[
                { label: t('admin.exercise_details.created'), value: formatStamp(row.created_at) },
                { label: t('admin.exercise_details.last_updated'), value: formatStamp(row.updated_at) },
              ]}
            />
          </Card>

          <ExerciseAttachments panel="admin" exerciseId={row.id} documents={row.documents} canEdit invalidates={queryKeys.admin.exercise(id)} />

          <Card title={t('admin.exercise_details.session_usage')} subtitle={t('admin.exercise_details.workout_sessions_where_this_exercise_is_assigned_results')}>
            <div className="flex flex-col gap-3">
              <StatGrid>
                <StatCard loading={usage.isPending} label={t('admin.exercise_details.matching_records')} value={usage.data?.stats.total ?? 0} />
                <StatCard loading={usage.isPending} label={t('admin.exercise_details.unique_sessions')} value={usage.data?.stats.unique_sessions ?? 0} delta={t('admin.exercise_details.across_value_patient_accounts', { value: usage.data?.stats.unique_patients ?? 0 })} />
              </StatGrid>
              <Toolbar
                search={<SearchInput value={search} placeholder={t('admin.exercise_details.search_patient_or_therapist_name')} onChange={(value) => { setSearch(value); setPage(1); }} />}
                filters={
                  <FilterSelect
                    label={t('admin.exercise_details.therapist')}
                    value={therapist}
                    options={[{ value: '', label: t('admin.exercise_details.all_therapists') }, ...(usage.data?.therapist_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
                    onChange={(value) => { setTherapist(value); setPage(1); }}
                  />
                }
              />
              <div className="flex flex-col gap-3">
                <SectionOverlay show={usage.isFetching} message={t('admin.exercise_details.loading_session_usage')} />
                {usage.isError && !usage.data ? (
                  <ErrorState size="compact" onRetry={() => void usage.refetch()} retrying={usage.isFetching} />
                ) : (
                  <DataTable
                    columns={usageColumns}
                    rows={usage.data?.rows ?? []}
                    rowKey={(item, index) => `${item.therapist_name}-${item.date}-${index}`}
                    empty={
                      !usage.isFetching ? (
                        <EmptyState icon={filteredUsage ? SearchIcon : HeartIcon} title={filteredUsage ? t('admin.exercise_details.no_rows_match_the_current_filters') : t('admin.exercise_details.no_session_usage_yet')} description={filteredUsage ? t('admin.exercise_details.try_adjusting_or_clearing_your_filters') : t('admin.exercise_details.this_exercise_is_not_assigned_to_any_workout')} />
                      ) : null
                    }
                  />
                )}
                {(usage.data?.pagination.last_page ?? 1) > 1 ? (
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p>{t('admin.exercise_details.showing')}{usage.data?.pagination.from}–{usage.data?.pagination.to}{t('admin.exercise_details.of')}{usage.data?.pagination.total}</p>
                    <span className="flex items-center gap-2">
                      <Button type="button" variant="secondary" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>{t('admin.exercise_details.previous')}</Button>
                      <Button type="button" variant="secondary" disabled={page >= (usage.data?.pagination.last_page ?? 1)} onClick={() => setPage((current) => current + 1)}>{t('admin.exercise_details.next')}</Button>
                    </span>
                  </div>
                ) : null}
              </div>
            </div>
          </Card>

          {editing ? <EditModal row={row} onClose={() => setEditing(false)} onSaved={refresh} /> : null}
        </div>
      ) : detail.isError ? (
        <ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} />
      ) : null}

      <ConfirmModal title={t('admin.exercise_details.delete_exercise')} dialogId="delete-movement" open={deleting} locked={remove.isPending} onClose={() => setDeleting(false)} onConfirm={() => remove.mutate()} confirmLabel={t('admin.exercise_details.delete')} busy={remove.isPending} busyLabel={t('admin.exercise_details.deleting')} confirmDisabled={remove.isPending} variant="alert">
        <p>{t('admin.exercise_details.delete_2')}<strong>{row?.name}</strong>{t('admin.exercise_details.and_its_attachments')}</p>
      </ConfirmModal>

    </Page>
  );
}

function EditModal({ row, onClose, onSaved }: { row: Detail; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState(row.edit);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = useMutation({
    mutationFn: async () => api.put(`/admin/exercises/${encodeURIComponent(row.id)}`, fields),
    onSuccess: () => { toast({ title: t('admin.exercise_details.exercise_updated_successfully'), status: 'success' }); onClose(); onSaved(); },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });
  return (
    <FormModal title={t('admin.exercise_details.edit_exercise')} dialogId="edit-movement-details" open locked={save.isPending} busy={save.isPending} submitLabel={t('admin.exercise_details.save_changes')} onClose={onClose} onSubmit={() => save.mutate()}>
      <ExerciseForm idPrefix="details-edit" fields={fields} options={row.options} errors={errors} mode="edit" onChange={setFields} />
    </FormModal>
  );
}


function formatStamp(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
}
