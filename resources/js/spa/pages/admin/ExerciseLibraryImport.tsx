import { useState } from 'react';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { Meter } from '@/components/common/Meter';
import { Text } from '@/components/common/Text';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Card } from '@/components/common/Card';
import { Subsection } from '@/components/common/Subsection';
import {
  useDeleteExerciseByName,
  useExerciseLibraryImport,
  useExerciseWipePreview,
  useQueueCoverBackfill,
  useQueueLibraryImport,
  useWipeExercises,
} from '@/lib/api/admin/exercises';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { formatCount } from './analyticsFormat';

const WIPE_WORD = 'WIPE';
const DELETE_WORD = 'DELETE';

export function ExerciseLibraryImportPage() {
  usePageMeta({ title: t('admin.exercise_library_import.exercise_library_import'), breadcrumbs: [{ url: '/admin-dashboard/exercises', label: t('admin.exercise_library_import.exercises') }, { url: null, label: t('admin.exercise_library_import.library_import') }] });

  const [search, setSearch] = useState('');
  const [searched, settleSearch] = useDebouncedValue(search);
  const [status, setStatus] = useState('');
  const [bodyArea, setBodyArea] = useState('');
  const [muscle, setMuscle] = useState('');
  const [wipe, setWipe] = useState<{ all: boolean; count: number } | null>(null);
  const [deleteOpen, setDeleteOpen] = useState(false);

  const meta = useExerciseLibraryImport(searched);
  const progress = meta.data?.progress;
  const exercises = meta.data?.exercises ?? [];

  const importAll = useQueueLibraryImport();
  const backfill = useQueueCoverBackfill();
  const wipeJob = useWipeExercises();
  const preview = useExerciseWipePreview();
  const queuing = importAll.isPending || backfill.isPending || wipeJob.isPending;
  const busy = progress?.active === true || queuing;
  const filters = { active_status: status, body_area: bodyArea, target_muscle: muscle };

  const range = useFormModal(useQueueLibraryImport(), {
    empty: () => ({ from: '', to: '' }),
    variables: (fields) => ({ from_source_id: Number(fields.from), to_source_id: Number(fields.to) }),
  });
  const removeByName = useFormModal(useDeleteExerciseByName(), {
    empty: () => ({ exercise_id: '' }),
    variables: (fields) => ({ id: fields.exercise_id, name: exercises.find((exercise) => exercise.id === fields.exercise_id)?.name ?? '' }),
  });

  // The picker starts fresh each time the modal opens or closes.
  const resetSearch = () => {
    setSearch('');
    settleSearch('');
  };
  const openRemoveByName = () => {
    resetSearch();
    removeByName.openWith();
  };

  const openWipe = (all: boolean) => preview.mutate({ wipeAll: all, filters }, { onSuccess: (count) => setWipe({ all, count }) });
  const confirmWipe = () => {
    if (wipe === null) return;
    wipeJob.mutate(wipe.all ? { wipe_all: true } : { wipe_all: false, ...filters }, { onSuccess: () => setWipe(null) });
  };

  const pickedName = exercises.find((exercise) => exercise.id === removeByName.fields.exercise_id)?.name ?? '';
  const metaFailed = meta.isError && meta.data === undefined;
  const header = <PageHeader title={t('admin.exercise_library_import.exercise_library_import')} subtitle={t('admin.exercise_library_import.library_import_subtitle')} />;

  if (metaFailed && !removeByName.open) {
    return (
      <Page>
        {header}
        <ErrorState onRetry={() => void meta.refetch()} retrying={meta.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      {header}

      <Card
        title={t('admin.exercise_library_import.import_card')}
        subtitle={t('admin.exercise_library_import.import_admin_library_exercises_from_public')}
      >
        <Stack gap="4">
          {progress?.active ? (
            <div role="status" aria-live="polite" aria-label={`${progress.label} progress`} className="flex flex-col gap-2">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <Text as="span" weight="medium">{progress.label}</Text>
                <Text as="span" tone="muted">
                  <strong>{progress.percent}%</strong>
                  {progress.total > 0 ? t('admin.exercise_library_import.processed_total_jobs', { processed: progress.processed, total: progress.total }) : ''}
                </Text>
              </div>
              <Meter value={progress.percent} label={progress.label} />
            </div>
          ) : null}
          <Cluster>
            <Button variant="primary" type="button" disabled={busy} onClick={() => importAll.mutate(null)} busy={importAll.isPending} busyLabel={t('admin.exercise_library_import.queuing')}>{t('admin.exercise_library_import.import_all')}</Button>
            <Button type="button" variant="secondary" disabled={busy} onClick={() => range.openWith()}>{t('admin.exercise_library_import.import_range')}</Button>
            <Button variant="secondary" type="button" disabled={busy} onClick={() => backfill.mutate()} busy={backfill.isPending} busyLabel={t('admin.exercise_library_import.queuing')}>{t('admin.exercise_library_import.attach_missing_images')}</Button>
          </Cluster>
        </Stack>
      </Card>

      <Card
        title={t('admin.exercise_library_import.danger_zone')}
        subtitle={t('admin.exercise_library_import.danger_zone_help')}
      >
        <Stack gap="6">
          <Subsection title={t('admin.exercise_library_import.delete_one_exercise')}>
            <Text tone="muted">{t('admin.exercise_library_import.delete_by_name_subtitle')}</Text>
            <Cluster>
              <Button type="button" variant="danger-outline" disabled={busy} onClick={openRemoveByName}>{t('admin.exercise_library_import.delete_by_name')}</Button>
            </Cluster>
          </Subsection>

          <Subsection title={t('admin.exercise_library_import.delete_library')}>
            <Text tone="muted">{t('admin.exercise_library_import.remove_exercises_and_their_attachments_from')}</Text>
            <Grid columns="stepped" gap="3">
              <FilterSelect
                label={t('admin.exercise_library_import.status')}
                value={status}
                options={[
                  { value: '', label: t('admin.exercise_library_import.any') },
                  { value: 'active', label: t('admin.exercise_library_import.active') },
                  { value: 'inactive', label: t('admin.exercise_library_import.inactive') },
                ]}
                onChange={setStatus}
              />
              <FilterSelect
                label={t('admin.exercise_library_import.body_area')}
                value={bodyArea}
                options={[{ value: '', label: t('admin.exercise_library_import.any') }, ...(meta.data?.body_areas ?? [])]}
                onChange={setBodyArea}
              />
              <FilterSelect
                label={t('admin.exercise_library_import.target_muscle')}
                value={muscle}
                options={[{ value: '', label: t('admin.exercise_library_import.any') }, ...(meta.data?.target_muscles ?? [])]}
                onChange={setMuscle}
              />
            </Grid>
            <Cluster>
              <Button type="button" variant="danger-outline" disabled={busy || preview.isPending} onClick={() => openWipe(true)}>{t('admin.exercise_library_import.wipe_all')}</Button>
              <Button type="button" variant="danger-outline" disabled={busy || preview.isPending} onClick={() => openWipe(false)}>{t('admin.exercise_library_import.wipe_matching_filters')}</Button>
            </Cluster>
          </Subsection>
        </Stack>
      </Card>

      <FormModal
        title={t('admin.exercise_library_import.import_exercise_range')}
        subtitle={t('admin.exercise_library_import.use_excel_exercise_id_values_not_backend_ids')}
        dialogId="library-import-range"
        busyLabel={t('admin.exercise_library_import.queuing')}
        submitLabel={t('admin.exercise_library_import.queue_import')}
        {...range.modal}
      >
        <Grid>
          <Field id="library-import-from" label={t('admin.exercise_library_import.from_exercise_id')} required error={range.errors.from_source_id}>
            <Input id="library-import-from" type="number" min={1} required invalid={range.errors.from_source_id !== undefined} placeholder={t('admin.exercise_library_import.from_id_placeholder')} value={range.fields.from} onChange={(event) => range.set({ from: event.target.value })} />
          </Field>
          <Field id="library-import-to" label={t('admin.exercise_library_import.to_exercise_id')} required error={range.errors.to_source_id}>
            <Input id="library-import-to" type="number" min={1} required invalid={range.errors.to_source_id !== undefined} placeholder={t('admin.exercise_library_import.to_id_placeholder')} value={range.fields.to} onChange={(event) => range.set({ to: event.target.value })} />
          </Field>
        </Grid>
      </FormModal>

      <ConfirmModal
        title={wipe?.all ? t('admin.exercise_library_import.wipe_all_exercises') : t('admin.exercise_library_import.wipe_matching_exercises')}
        dialogId={wipe?.all ? 'wipe-all-library' : 'wipe-filtered-library'}
        open={wipe !== null}
        locked={wipeJob.isPending}
        onClose={() => setWipe(null)}
        onConfirm={confirmWipe}
        confirmLabel={wipe?.all ? t('admin.exercise_library_import.wipe_all') : t('admin.exercise_library_import.wipe_matching')}
        busy={wipeJob.isPending}
        busyLabel={t('admin.exercise_library_import.queuing')}
        confirmDisabled={wipeJob.isPending}
        variant="danger"
        impact={<Text weight="medium">{t('admin.exercise_library_import.wipe_impact', { count: formatCount(wipe?.count ?? 0) })}</Text>}
        requireText={{ word: WIPE_WORD, prompt: t('admin.exercise_library_import.type_word_prompt', { word: WIPE_WORD }), label: t('admin.exercise_library_import.type_word_label', { word: WIPE_WORD }) }}
      >
        <Text>{t(wipe?.all ? 'admin.exercise_library_import.wipe_all_body' : 'admin.exercise_library_import.wipe_matching_body', { count: formatCount(wipe?.count ?? 0) })}</Text>
      </ConfirmModal>

      <FormModal
        title={t('admin.exercise_library_import.delete_by_name_title')}
        subtitle={t('admin.exercise_library_import.delete_by_name_subtitle')}
        dialogId="delete-movement-by-name"
        submitLabel={t('admin.exercise_library_import.review_deletion')}
        {...removeByName.modal}
        locked={removeByName.pending || deleteOpen}
        onSubmit={() => {
          if (removeByName.fields.exercise_id !== '') setDeleteOpen(true);
        }}
        onClose={() => {
          removeByName.modal.onClose();
          resetSearch();
        }}
      >
        <Stack gap="3">
          <Field id="delete-by-name-search" label={t('admin.exercise_library_import.search')}>
            <Input id="delete-by-name-search" placeholder={t('admin.exercise_library_import.search_placeholder')} value={search} onChange={(event) => setSearch(event.target.value)} />
          </Field>
          {metaFailed ? (
            <ErrorState size="compact" onRetry={() => void meta.refetch()} retrying={meta.isFetching} />
          ) : (
            <Field id="delete-by-name-movement" label={t('admin.exercise_library_import.exercise')} required error={removeByName.errors.exercise_id}>
              <Select id="delete-by-name-movement" required invalid={removeByName.errors.exercise_id !== undefined} value={removeByName.fields.exercise_id} onChange={(event) => removeByName.set({ exercise_id: event.target.value })}>
                <option value="">{t('admin.exercise_library_import.select_an_exercise')}</option>
                {exercises.map((exercise) => <option key={exercise.id} value={exercise.id}>{exercise.name}</option>)}
              </Select>
            </Field>
          )}
        </Stack>
      </FormModal>

      <ConfirmModal
        title={t('admin.exercise_library_import.delete_exercise_title')}
        dialogId="delete-movement-confirm"
        open={deleteOpen}
        locked={removeByName.pending}
        onClose={() => setDeleteOpen(false)}
        onConfirm={() => removeByName.submitWith({ onSuccess: () => setDeleteOpen(false), onError: () => setDeleteOpen(false) })}
        confirmLabel={t('admin.exercise_library_import.delete_exercise')}
        busy={removeByName.pending}
        busyLabel={t('admin.exercise_library_import.deleting')}
        confirmDisabled={removeByName.pending}
        variant="danger"
        impact={<Text weight="medium">{t('admin.exercise_library_import.delete_impact', { name: pickedName })}</Text>}
        requireText={{ word: DELETE_WORD, prompt: t('admin.exercise_library_import.type_word_prompt', { word: DELETE_WORD }), label: t('admin.exercise_library_import.type_word_label', { word: DELETE_WORD }) }}
      >
        <Text>{t('admin.exercise_library_import.delete_exercise_body', { name: pickedName })}</Text>
      </ConfirmModal>
    </Page>
  );
}
