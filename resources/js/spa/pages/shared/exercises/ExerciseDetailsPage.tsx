import { useState } from 'react';
import { Stack } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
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
import { EntityHeader } from '@/components/common/layout/EntityHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Pagination } from '@/components/common/Pagination';
import type { AdminExerciseUsage, AdminExerciseUsageRow } from '@/lib/api/admin/exercises';
import { isNotFound } from '@/lib/api/errors';
import type { PhysioExerciseUsage, PhysioExerciseUsageRow } from '@/lib/api/physio/exercises';
import {
  isAdminExercise,
  useDeleteExercise,
  useExercise,
  useExerciseUsage,
  type ExercisePanel,
  type ExerciseUsage,
} from '@/lib/api/shared/exercises';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t, tChoice } from '@/lib/i18n/t';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { levelLabel } from '@/components/common/exercises/levelText';
import { ExerciseAttachments } from './ExerciseAttachments';
import {
  ExerciseFormFields,
  blankExerciseForm,
  exerciseFormTarget,
  exerciseFormValues,
  useUpdateExercise,
  type ExerciseFormTarget,
  type ExerciseFormValues,
} from './ExerciseFormFields';

const dash = '—';

const isAdminUsage = (usage: ExerciseUsage): usage is AdminExerciseUsage => 'therapist_filter_options' in usage;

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
  const [debounced] = useDebouncedValue(search);
  const [therapist, setTherapist] = useState('');
  const [patientId, setPatientId] = useState('');
  const [injuryId, setInjuryId] = useState('');
  const [preset, setPreset] = useState('all');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [page, setPage] = useState(1);

  const detail = useExercise(panel, id);
  const usage = useExerciseUsage(panel, id, admin ? { page, search: debounced, therapist } : { page, search: debounced, patientId, injuryId, preset, from, to });
  const data = detail.data;
  const adminData = data && isAdminExercise(data) ? data : undefined;
  const physioData = data && !isAdminExercise(data) ? data : undefined;
  const adminUsage: AdminExerciseUsage | undefined = usage.data && isAdminUsage(usage.data) ? usage.data : undefined;
  const physioUsage: PhysioExerciseUsage | undefined = usage.data && !isAdminUsage(usage.data) ? usage.data : undefined;

  usePageMeta({
    title: data?.name || (admin ? t('admin.exercise_details.exercise_details') : t('physio.exercise_details.exercise')),
    breadcrumbs: [
      { url: listUrl, label: admin ? t('admin.exercise_details.exercises') : t('physio.exercise_details.exercises') },
      { url: null, label: data?.name || (admin ? t('admin.exercise_details.exercise') : t('physio.exercise_details.exercise_details')) },
    ],
  });

  const deletion = useDeleteExercise(panel);
  const removing = deletion.isPending;
  const remove = () => deletion.mutate({ id, name: data?.name ?? '' }, { onSuccess: () => void navigate(listUrl) });

  const edit = useFormModal<ExerciseFormValues, { id: string; values: ExerciseFormValues }, unknown, ExerciseFormTarget>(useUpdateExercise(panel), {
    empty: () => blankExerciseForm(),
    variables: (values, target) => ({ id: target?.id ?? '', values }),
  });
  const openEdit = () => {
    if (data) edit.openWith(exerciseFormValues(data.edit), exerciseFormTarget(id, data));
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
  if (!data) return <Page><PageSkeleton variant="detail" /></Page>;

  const canEdit = adminData !== undefined || physioData?.can_edit === true;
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

  const classification = adminData
    ? [adminData.body_area_label, adminData.difficulty_label, adminData.target_muscle_label]
    : [physioData?.body_area_label, levelLabel(physioData?.difficulety_klevel, physioData?.difficulty_label ?? ''), physioData?.target_muscle_label];

  const adminColumns: DataTableColumn<AdminExerciseUsageRow>[] = [
    { key: 'patient', header: t('admin.exercise_details.patient_id'), render: (row) => (row.patient_user_id ? `#${row.patient_user_id}` : dash) },
    { key: 'therapist', header: t('admin.exercise_details.therapist'), primary: true, render: (row) => row.therapist_name },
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
  const uniquePatients = usage.data?.stats.unique_patients ?? 0;

  const deleteVariant = admin ? 'danger-outline' : 'danger';

  return (
    <Page>
      <div className="flex flex-col gap-6">
        <EntityHeader
          layout={admin ? 'identity' : 'default'}
          title={data.name || dash}
          meta={admin ? t('admin.exercise_details.review_classification_library_status_and_session_usage_for') : t('physio.exercise_details.exercise_library')}
          badges={admin ? (
            <>
              <StatusBadge status={data.is_active ? 'active' : 'inactive'} />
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
                <Button writes variant="secondary" type="button" icon={<Icon icon={SquarePenIcon} />} onClick={openEdit}>
                  {admin ? t('admin.exercise_details.edit') : t('physio.exercise_details.edit')}
                </Button>
              ) : null}
              {admin || data.can_delete ? (
                <Button writes
                  variant={deleteVariant}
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

        {adminData ? (
          <>
            <div className="grid gap-4 md:grid-cols-2">
              <Card title={t('admin.exercise_details.classification')}>
                <DescriptionList
                  items={[
                    { label: t('admin.exercise_details.body_area'), value: classification[0] || dash },
                    { label: t('admin.exercise_details.difficulty'), value: classification[1] || dash },
                    { label: t('admin.exercise_details.target_muscle'), value: classification[2] || dash },
                    { label: t('admin.exercise_details.equipment'), value: adminData.equipment_needed.trim() || dash },
                  ]}
                />
              </Card>
              <Card title={t('admin.exercise_details.library_status')}>
                <DescriptionList
                  items={[
                    { label: t('admin.exercise_details.status'), value: adminData.is_active ? t('admin.exercise_details.status_active_value') : t('admin.exercise_details.status_inactive_value') },
                    { label: t('admin.exercise_details.library_type'), value: adminData.is_default ? t('admin.exercise_details.type_default_value') : t('admin.exercise_details.type_custom_value') },
                    { label: t('admin.exercise_details.attachments'), value: String(adminData.documents_count) },
                    { label: t('admin.exercise_details.exercise_id'), value: `#${adminData.exercise_number}` },
                  ]}
                />
              </Card>
            </div>
            <Card title={t('admin.exercise_details.description')}>
              <Text>{adminData.desc.trim() || dash}</Text>
            </Card>
            <Card title={t('admin.exercise_details.instructions')}>
              <Text preWrap>{adminData.instructions.trim() || dash}</Text>
            </Card>
            <Card title={t('admin.exercise_details.video')}>
              {adminData.video_url ? (
                <a href={adminData.video_url} target="_blank" rel="noopener noreferrer">{adminData.video_url}</a>
              ) : (
                <Text>{dash}</Text>
              )}
            </Card>
            <Card title={t('admin.exercise_details.audit')}>
              <DescriptionList
                items={[
                  { label: t('admin.exercise_details.created'), value: adminData.created_at_label || dash },
                  { label: t('admin.exercise_details.last_updated'), value: adminData.updated_at_label || dash },
                ]}
              />
            </Card>
          </>
        ) : (
          <Card
            title={t('physio.exercise_details.exercise_overview')}
            subtitle={t('physio.exercise_details.key_attributes_purpose_and_how_to_perform_this')}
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
                <Text>
                  <a href={data.video_url} target="_blank" rel="noopener noreferrer">{t('physio.exercise_details.watch_exercise_video')}</a>
                </Text>
              ) : null}
              <Stack gap="2">
                <Text>{t('physio.exercise_details.description')}</Text>
                <Text dir="auto">{data.desc.trim() || t('physio.exercise_details.no_description_provided')}</Text>
              </Stack>
              <Stack gap="2">
                <Text>{t('physio.exercise_details.exercise_flow')}</Text>
                {data.instruction_steps.length > 1 ? (
                  <ol>
                    {data.instruction_steps.map((step, index) => <li key={`${index}-${step}`} dir="auto">{step}</li>)}
                  </ol>
                ) : (
                  <Text dir="auto">{data.instruction_steps[0] ?? t('physio.exercise_details.no_instructions_provided')}</Text>
                )}
              </Stack>
            </div>
          </Card>
        )}

        <ExerciseAttachments panel={panel} exerciseId={data.id} documents={data.documents} canEdit={canEdit} />

        <Card
          title={admin ? t('admin.exercise_details.session_usage') : t('physio.exercise_details.session_usage')}
          subtitle={admin ? t('admin.exercise_details.workout_sessions_where_this_exercise_is_assigned_results') : t('physio.exercise_details.workout_session_records_for_this_exercise_across_your')}
        >
          <div className="flex flex-col gap-4">
            {admin ? (
              <>
                {usage.data ? (
                  <Text>
                    {t('admin.exercise_details.usage_sentence', {
                      records: tChoice('admin.exercise_details.usage_records', usage.data.stats.total),
                      sessions: tChoice('admin.exercise_details.usage_sessions', usage.data.stats.unique_sessions),
                      patients: tChoice('admin.exercise_details.usage_patients', uniquePatients),
                    })}
                  </Text>
                ) : null}
                {pagination?.capped ? <Text>{t('admin.exercise_details.capped_rows')}</Text> : null}
              </>
            ) : null}
            <FilterBar
              search={{
                value: search,
                onChange: filterTo(setSearch),
                placeholder: admin ? t('admin.exercise_details.search_patient_or_therapist_name') : t('physio.exercise_details.search_patient_or_case_name'),
              }}
              filters={admin ? (
                <FilterSelect
                  label={t('admin.exercise_details.therapist')}
                  value={therapist}
                  onChange={filterTo(setTherapist)}
                  options={[{ value: '', label: t('admin.exercise_details.all_therapists') }, ...(adminUsage?.therapist_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
                />
              ) : (
                <>
                  <FilterSelect
                    label={t('physio.exercise_details.patient')}
                    value={patientId}
                    onChange={filterTo(setPatientId)}
                    options={[{ value: '', label: t('physio.exercise_details.all_patients') }, ...(physioUsage?.patient_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
                  />
                  <FilterSelect
                    label={t('physio.exercise_details.case')}
                    value={injuryId}
                    onChange={filterTo(setInjuryId)}
                    options={[{ value: '', label: t('physio.exercise_details.all_cases') }, ...(physioUsage?.injury_filter_options ?? []).map((option) => ({ value: option.id, label: option.label }))]}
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
              active={usageFiltered}
              onClear={resetUsage}
              busy={usage.isFetching}
            />
            {admin && usageFiltered && pagination ? (
              <Text>{t('admin.exercise_details.filters_active_page', { page: pagination.current_page, last: pagination.last_page })}</Text>
            ) : null}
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
              {usage.isError && usage.data === undefined ? (
                <ErrorState size="compact" onRetry={() => void usage.refetch()} retrying={usage.isFetching} />
              ) : admin ? (
                <DataTable appearance="admin" columns={adminColumns} rows={adminUsage?.rows ?? []} rowKey={(row, index) => `${row.therapist_name}-${row.date}-${index}`} loading={usage.isLoading} refetching={usage.isFetching && !usage.isLoading} empty={usageEmpty} />
              ) : (
                <DataTable columns={physioColumns} rows={physioUsage?.rows ?? []} rowKey={(row) => row.id} loading={usage.isLoading} refetching={usage.isFetching && !usage.isLoading} empty={usageEmpty} />
              )}
              {pagination && pagination.last_page > 1 ? (
                admin ? (
                  <Pagination
                    variant="footer"
                    look="admin"
                    total={pagination.total}
                    perPage={pagination.per_page}
                    currentPage={page}
                    hasMore={page < pagination.last_page}
                    hasPrev={page > 1}
                    label={t('admin.exercise_details.sessions_label')}
                    onPrev={() => setPage(Math.max(1, page - 1))}
                    onNext={() => setPage(page + 1)}
                  />
                ) : (
                  <Pagination
                    page={page}
                    lastPage={pagination.last_page}
                    onPage={setPage}
                    total={pagination.total}
                    perPage={pagination.per_page}
                    label={t('physio.exercise_details.sessions')}
                    showSummary
                  />
                )
              ) : null}
              {admin && pagination?.capped ? <Text>{t('admin.exercise_details.max_displayed')}</Text> : null}
            </div>
          </div>
        </Card>
      </div>

      <FormModal
        title={admin ? t('admin.exercise_details.edit_exercise') : t('physio.exercise_details.edit_exercise')}
        subtitle={admin ? t('admin.exercise_details.edit_exercise_subtitle', { id: adminData?.exercise_number ?? '' }) : t('physio.exercise_details.update_this_exercise')}
        dialogId={admin ? 'edit-movement-details' : 'library-details-edit-dialog'}
        size="lg"
        busyLabel={t(admin ? 'admin.exercise_details.saving_label' : 'physio.exercise_details.saving')}
        submitLabel={admin ? t('admin.exercise_details.save_changes') : t('physio.exercise_details.save_changes')}
        {...edit.modal}
      >
        {edit.target ? (
          <ExerciseFormFields panel={panel} idPrefix="details-edit" mode="edit" fields={edit.fields} target={edit.target} errors={edit.errors} onChange={edit.set} />
        ) : null}
      </FormModal>
      <ConfirmModal writes
        title={admin ? t('admin.exercise_details.delete_exercise') : t('physio.exercise_details.delete_exercise')}
        subtitle={admin ? t('admin.exercise_details.delete_subtitle') : t('physio.exercise_details.remove_name_from_your_library', { name: data.name })}
        dialogId={admin ? 'delete-movement' : 'delete-exercise'}
        open={deleting}
        locked={removing}
        onClose={() => setDeleting(false)}
        onConfirm={remove}
        confirmLabel={admin ? t('admin.exercise_details.delete_exercise_confirm') : t('physio.exercise_details.delete_exercise_2')}
        busy={removing}
        busyLabel={t(admin ? 'admin.exercise_details.deleting_label' : 'physio.exercise_details.deleting')}
        confirmDisabled={removing}
        variant="danger"
        impact={admin ? t('admin.exercise_details.delete_body', { name: data.name }) : undefined}
      >
        {admin
          ? <Text>{t('admin.exercise_details.delete_hint')}</Text>
          : <Text>{t('physio.exercise_details.this_cannot_be_undone_exercises_already_used')}</Text>}
      </ConfirmModal>
    </Page>
  );
}
