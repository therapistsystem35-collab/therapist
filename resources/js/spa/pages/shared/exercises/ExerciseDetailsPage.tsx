import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DatePicker } from '@/components/common/DatePicker';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { HeartIcon, Icon, SearchIcon, SquarePenIcon, Trash2Icon } from '@/components/common/icons';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Pagination } from '@/components/common/Pagination';
import { SearchInput } from '@/components/common/SearchInput';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import {
  useAdminExercise,
  useAdminExerciseUsage,
  useDeleteAdminExercise,
  type AdminExerciseUsageRow,
} from '@/lib/api/admin/exercises';
import { isNotFound } from '@/lib/api/errors';
import {
  useDeletePhysioExercise,
  usePhysioExercise,
  usePhysioExerciseUsage,
  type PhysioExerciseUsageRow,
} from '@/lib/api/physio/exercises';
import type { ExercisePanel } from '@/lib/api/shared/exercises';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { ExerciseAttachments } from './ExerciseAttachments';
import {
  ExerciseFormFields,
  adminFormTarget,
  blankExerciseForm,
  exerciseFormValues,
  physioFormTarget,
  useUpdateExercise,
  type ExerciseFormTarget,
  type ExerciseFormValues,
} from './ExerciseFormFields';

const dash = '—';

/**
 * One exercise: classification, instructions, attachments and where it is used. The admin page adds the
 * library status and audit dates and filters usage by therapist; the physio page filters usage by patient,
 * case and date, and only edits or deletes the therapist's own exercises.
 */
export function ExerciseDetailsPage({ panel }: { panel: ExercisePanel }) {
  const admin = panel === 'admin';
  const listUrl = admin ? '/admin-dashboard/exercises' : '/physio-dashboard/exercises';
  const [params] = useSearchParams();
  const id = params.get('exercise') ?? '';
  const navigate = useNavigate();
  const [deleting, setDeleting] = useState(false);
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [therapist, setTherapist] = useState('');
  const [patientId, setPatientId] = useState('');
  const [injuryId, setInjuryId] = useState('');
  const [preset, setPreset] = useState('all');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [page, setPage] = useState(1);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search), 200);
    return () => window.clearTimeout(timer);
  }, [search]);

  const adminDetail = useAdminExercise(id, admin);
  const physioDetail = usePhysioExercise(id, !admin);
  const detail = admin ? adminDetail : physioDetail;
  const adminUsage = useAdminExerciseUsage(id, { page, search: debounced, therapist }, admin);
  const physioUsage = usePhysioExerciseUsage(id, { page, search: debounced, patientId, injuryId, preset, from, to }, !admin);
  const usage = admin ? adminUsage : physioUsage;
  const data = detail.data;

  usePageMeta({
    title: data?.name || (admin ? t('admin.exercise_details.exercise_details') : t('physio.exercise_details.exercise')),
    breadcrumbs: [
      { url: listUrl, label: admin ? t('admin.exercise_details.exercises') : t('physio.exercise_details.exercises') },
      { url: null, label: data?.name || (admin ? t('admin.exercise_details.exercise') : t('physio.exercise_details.exercise_details')) },
    ],
  });

  const removeAdmin = useDeleteAdminExercise();
  const removePhysio = useDeletePhysioExercise();
  const removing = admin ? removeAdmin.isPending : removePhysio.isPending;
  const remove = () => {
    const back = () => void navigate(listUrl);
    if (admin) removeAdmin.mutate(id, { onSuccess: back });
    else removePhysio.mutate({ id, name: data?.name ?? '' }, { onSuccess: back });
  };

  const edit = useFormModal<ExerciseFormValues, { id: string; values: ExerciseFormValues }, unknown, ExerciseFormTarget>(useUpdateExercise(panel), {
    empty: () => blankExerciseForm(),
    variables: (values, target) => ({ id: target?.id ?? '', values }),
  });
  const openEdit = () => {
    if (adminDetail.data) edit.openWith(exerciseFormValues(adminDetail.data.edit), adminFormTarget(id, adminDetail.data.options));
    else if (physioDetail.data) edit.openWith(exerciseFormValues(physioDetail.data.edit), physioFormTarget(id, physioDetail.data.catalog, physioDetail.data.legacy));
  };

  if (id !== '' && detail.isError && !isNotFound(detail.error)) {
    return <Page><ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} /></Page>;
  }
  if (id === '' || detail.isError) {
    return (
      <Page>
        <PageHeader title={admin ? t('admin.exercise_details.exercise') : t('physio.exercise_details.exercise')} />
        <EmptyState title={admin ? t('admin.exercise_details.exercise_not_found') : t('physio.exercise_details.exercise_not_found')} />
      </Page>
    );
  }
  if (!data) return null;

  const canEdit = adminDetail.data !== undefined || physioDetail.data?.can_edit === true;
  const usageFiltered = debounced !== '' || therapist !== '' || patientId !== '' || injuryId !== '' || preset !== 'all';
  const resetUsage = () => {
    setSearch('');
    setTherapist('');
    setPatientId('');
    setInjuryId('');
    setPreset('all');
    setFrom('');
    setTo('');
    setPage(1);
  };
  const filterTo = (set: (value: string) => void) => (value: string) => {
    set(value);
    setPage(1);
  };

  const classification = adminDetail.data
    ? [adminDetail.data.body_area, adminDetail.data.difficulety_klevel, adminDetail.data.target_munscle]
    : [physioDetail.data?.body_area_label, physioDetail.data?.difficulty_label, physioDetail.data?.target_muscle_label];

  const adminColumns: DataTableColumn<AdminExerciseUsageRow>[] = [
    { key: 'therapist', header: t('admin.exercise_details.therapist'), render: (row) => row.therapist_name },
    { key: 'date', header: t('admin.exercise_details.date'), render: (row) => row.date || dash },
  ];
  const physioColumns: DataTableColumn<PhysioExerciseUsageRow>[] = [
    { key: 'patient_name', header: t('physio.exercise_details.patient') },
    { key: 'date', header: t('physio.exercise_details.session_date'), render: (row) => row.date || dash },
    { key: 'case', header: t('physio.exercise_details.case'), render: (row) => [row.injury_title || dash, row.injury_body_area].filter(Boolean).join(' · ') },
    { key: 'sets', header: t('physio.exercise_details.sets'), render: (row) => row.sets ?? dash },
    { key: 'reps', header: t('physio.exercise_details.reps'), render: (row) => row.reps ?? dash },
    { key: 'weight_label', header: t('physio.exercise_details.weight') },
    { key: 'duration_label', header: t('physio.exercise_details.duration') },
    { key: 'notes', header: t('physio.exercise_details.notes'), render: (row) => row.notes || dash },
  ];
  const usageEmpty = !usage.isFetching ? (
    <EmptyState
      size="compact"
      icon={usageFiltered ? SearchIcon : HeartIcon}
      title={usageFiltered
        ? (admin ? t('admin.exercise_details.no_rows_match_the_current_filters') : t('physio.exercise_details.no_rows_match_the_current_filters'))
        : (admin ? t('admin.exercise_details.no_session_usage_yet') : t('physio.exercise_details.this_exercise_is_not_used_in_any_of'))}
      description={admin ? (usageFiltered ? t('admin.exercise_details.try_adjusting_or_clearing_your_filters') : t('admin.exercise_details.this_exercise_is_not_assigned_to_any_workout')) : undefined}
    />
  ) : null;
  const pagination = usage.data?.pagination;

  return (
    <Page>
      <div className="flex flex-col gap-6">
        <DetailHeader
          title={data.name || dash}
          meta={admin ? t('admin.exercise_details.review_classification_library_status_and_session_usage_for') : t('physio.exercise_details.exercise_library')}
          badges={admin ? (
            <>
              <Badge tone={data.is_active ? 'success' : 'neutral'}>{data.is_active ? t('admin.exercise_details.active') : t('admin.exercise_details.inactive')}</Badge>
              <Badge tone="neutral">{data.is_default ? t('admin.exercise_details.default_library') : t('admin.exercise_details.custom')}</Badge>
            </>
          ) : (
            <>
              {data.is_default ? <Badge>{t('physio.exercise_details.default_library')}</Badge> : null}
              {!data.is_default && !data.is_active ? <Badge tone="warning">{t('physio.exercise_details.inactive')}</Badge> : null}
            </>
          )}
          actions={(
            <div className="flex flex-wrap items-center gap-2">
              {canEdit ? (
                <Button variant="secondary" type="button" icon={<Icon icon={SquarePenIcon} />} onClick={openEdit}>
                  {admin ? t('admin.exercise_details.edit') : t('physio.exercise_details.edit')}
                </Button>
              ) : null}
              {admin || data.can_delete ? (
                <Button
                  variant="danger"
                  type="button"
                  icon={<Icon icon={Trash2Icon} />}
                  disabled={!data.can_delete}
                  title={admin ? (data.can_delete ? t('admin.exercise_details.delete_this_exercise') : t('admin.exercise_details.cannot_delete_this_exercise_is_used_in_one')) : undefined}
                  onClick={() => setDeleting(true)}
                >
                  {admin ? t('admin.exercise_details.delete') : t('physio.exercise_details.delete')}
                </Button>
              ) : null}
            </div>
          )}
        />

        <Card
          title={admin ? t('admin.exercise_details.classification') : t('physio.exercise_details.exercise_overview')}
          subtitle={admin ? undefined : t('physio.exercise_details.key_attributes_purpose_and_how_to_perform_this')}
        >
          <div className="flex flex-col gap-4">
            <DescriptionList
              columns={2}
              items={[
                { label: t('physio.exercise_details.body_area'), value: classification[0] || dash },
                { label: t('physio.exercise_details.difficulty'), value: classification[1] || dash },
                { label: t('physio.exercise_details.target_muscle'), value: classification[2] || dash },
                { label: t('physio.exercise_details.equipment'), value: data.equipment_needed.trim() || dash },
              ]}
            />
            {data.video_url ? (
              <p>
                <a href={data.video_url} target="_blank" rel="noopener noreferrer">{t('physio.exercise_details.watch_exercise_video')}</a>
              </p>
            ) : null}
            <div>
              <p>{t('physio.exercise_details.description')}</p>
              <p>{data.desc.trim() || t('physio.exercise_details.no_description_provided')}</p>
            </div>
            <div>
              <p>{t('physio.exercise_details.exercise_flow')}</p>
              {data.instruction_steps.length > 1 ? (
                <ol>
                  {data.instruction_steps.map((step, index) => <li key={`${index}-${step}`}>{step}</li>)}
                </ol>
              ) : (
                <p>{data.instruction_steps[0] ?? t('physio.exercise_details.no_instructions_provided')}</p>
              )}
            </div>
          </div>
        </Card>

        {adminDetail.data ? (
          <div className="grid gap-4 md:grid-cols-2">
            <Card title={t('admin.exercise_details.library_status')}>
              <DescriptionList
                items={[
                  { label: t('admin.exercise_details.status'), value: adminDetail.data.is_active ? t('admin.exercise_details.status_active_value') : t('admin.exercise_details.status_inactive_value') },
                  { label: t('admin.exercise_details.library_type'), value: adminDetail.data.is_default ? t('admin.exercise_details.type_default_value') : t('admin.exercise_details.type_custom_value') },
                  { label: t('admin.exercise_details.attachments'), value: String(adminDetail.data.documents_count) },
                ]}
              />
            </Card>
            <Card title={t('admin.exercise_details.audit')}>
              <DescriptionList
                items={[
                  { label: t('admin.exercise_details.created'), value: formatStamp(adminDetail.data.created_at) },
                  { label: t('admin.exercise_details.last_updated'), value: formatStamp(adminDetail.data.updated_at) },
                ]}
              />
            </Card>
          </div>
        ) : null}

        <ExerciseAttachments panel={panel} exerciseId={data.id} documents={data.documents} canEdit={canEdit} />

        <Card
          title={admin ? t('admin.exercise_details.session_usage') : t('physio.exercise_details.session_usage')}
          subtitle={admin ? t('admin.exercise_details.workout_sessions_where_this_exercise_is_assigned_results') : t('physio.exercise_details.workout_session_records_for_this_exercise_across_your')}
        >
          <div className="flex flex-col gap-4">
            {admin ? (
              <StatGrid>
                <StatCard loading={adminUsage.isPending} label={t('admin.exercise_details.matching_records')} value={adminUsage.data?.stats.total ?? 0} />
                <StatCard
                  loading={adminUsage.isPending}
                  label={t('admin.exercise_details.unique_sessions')}
                  value={adminUsage.data?.stats.unique_sessions ?? 0}
                  delta={t('admin.exercise_details.across_value_patient_accounts', { value: adminUsage.data?.stats.unique_patients ?? 0 })}
                />
              </StatGrid>
            ) : null}
            <Toolbar
              search={(
                <SearchInput
                  value={search}
                  placeholder={admin ? t('admin.exercise_details.search_patient_or_therapist_name') : t('physio.exercise_details.search_patient_or_case_name')}
                  onChange={filterTo(setSearch)}
                />
              )}
              filters={admin ? (
                <FilterSelect
                  label={t('admin.exercise_details.therapist')}
                  value={therapist}
                  onChange={filterTo(setTherapist)}
                  options={[{ value: '', label: t('admin.exercise_details.all_therapists') }, ...(adminUsage.data?.therapist_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
                />
              ) : (
                <>
                  <FilterSelect
                    label={t('physio.exercise_details.patient')}
                    value={patientId}
                    onChange={filterTo(setPatientId)}
                    options={[{ value: '', label: t('physio.exercise_details.all_patients') }, ...(physioUsage.data?.patient_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
                  />
                  <FilterSelect
                    label={t('physio.exercise_details.case')}
                    value={injuryId}
                    onChange={filterTo(setInjuryId)}
                    options={[{ value: '', label: t('physio.exercise_details.all_cases') }, ...(physioUsage.data?.injury_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
                  />
                  <FilterSelect
                    label={t('physio.exercise_details.date')}
                    value={preset}
                    onChange={filterTo(setPreset)}
                    options={[
                      { value: 'all', label: t('physio.exercise_details.all_time') },
                      { value: '7d', label: t('physio.exercise_details.last_7_days') },
                      { value: '30d', label: t('physio.exercise_details.last_30_days') },
                      { value: '90d', label: t('physio.exercise_details.last_90_days') },
                      { value: 'custom', label: t('physio.exercise_details.custom_range') },
                    ]}
                  />
                </>
              )}
              actions={usageFiltered ? <Button variant="ghost" type="button" onClick={resetUsage}>{t('physio.exercise_details.reset_filters')}</Button> : undefined}
            />
            {!admin && preset === 'custom' ? (
              <div className="flex flex-wrap items-center gap-3">
                <Field id="usage-from" label={t('physio.exercise_details.from')}>
                  <DatePicker id="usage-from" value={from} onChange={filterTo(setFrom)} />
                </Field>
                <Field id="usage-to" label={t('physio.exercise_details.to')}>
                  <DatePicker id="usage-to" value={to} onChange={filterTo(setTo)} />
                </Field>
              </div>
            ) : null}

            <div className="flex flex-col gap-3">
              <SectionOverlay show={usage.isFetching && usage.data !== undefined} message={admin ? t('admin.exercise_details.loading_session_usage') : undefined} />
              {usage.isError && usage.data === undefined ? (
                <ErrorState size="compact" onRetry={() => void usage.refetch()} retrying={usage.isFetching} />
              ) : admin ? (
                <DataTable columns={adminColumns} rows={adminUsage.data?.rows ?? []} rowKey={(row, index) => `${row.therapist_name}-${row.date}-${index}`} loading={adminUsage.isLoading} empty={usageEmpty} />
              ) : (
                <DataTable columns={physioColumns} rows={physioUsage.data?.rows ?? []} rowKey={(row) => row.id} loading={physioUsage.isLoading} empty={usageEmpty} />
              )}
              {pagination && pagination.last_page > 1 ? (
                <Pagination
                  page={page}
                  lastPage={pagination.last_page}
                  onPage={setPage}
                  total={pagination.total}
                  perPage={pagination.per_page}
                  label={t('physio.exercise_details.sessions')}
                  showSummary
                />
              ) : null}
            </div>
          </div>
        </Card>
      </div>

      <FormModal
        title={admin ? t('admin.exercise_details.edit_exercise') : t('physio.exercise_details.edit_exercise')}
        subtitle={admin ? undefined : t('physio.exercise_details.update_this_exercise')}
        dialogId={admin ? 'edit-movement-details' : 'library-details-edit-dialog'}
        size="wide"
        busyLabel={t('physio.exercise_details.saving')}
        submitLabel={admin ? t('admin.exercise_details.save_changes') : t('physio.exercise_details.save_changes')}
        {...edit.modal}
      >
        {edit.target ? (
          <ExerciseFormFields panel={panel} idPrefix="details-edit" mode="edit" fields={edit.fields} target={edit.target} errors={edit.errors} onChange={edit.set} />
        ) : null}
      </FormModal>
      <ConfirmModal
        title={admin ? t('admin.exercise_details.delete_exercise') : t('physio.exercise_details.delete_exercise')}
        subtitle={admin ? undefined : t('physio.exercise_details.remove_name_from_your_library', { name: data.name })}
        dialogId={admin ? 'delete-movement' : 'delete-exercise'}
        open={deleting}
        locked={removing}
        onClose={() => setDeleting(false)}
        onConfirm={remove}
        confirmLabel={admin ? t('admin.exercise_details.delete') : t('physio.exercise_details.delete_exercise_2')}
        busy={removing}
        busyLabel={t('physio.exercise_details.deleting')}
        confirmDisabled={removing}
        variant="danger"
      >
        {admin
          ? <p>{t('admin.exercise_details.delete_2')}<strong>{data.name}</strong>{t('admin.exercise_details.and_its_attachments')}</p>
          : <p>{t('physio.exercise_details.this_cannot_be_undone_exercises_already_used')}</p>}
      </ConfirmModal>
    </Page>
  );
}

function formatStamp(value: string | null): string {
  if (!value) return dash;
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? dash : date.toLocaleString();
}
