import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

type Progress = { active: boolean; percent: number; processed: number; total: number; label: string; kind: string };
type Meta = {
  progress: Progress;
  body_areas: string[];
  target_muscles: string[];
  exercises: Array<{ id: string; name: string }>;
};

export function ExerciseLibraryImportPage() {
  usePageMeta({ title: t('admin.exercise_library_import.exercise_library_import'), breadcrumbs: [{ url: null, label: t('admin.exercise_library_import.library_import') }] });

  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [rangeOpen, setRangeOpen] = useState(false);
  const [fromId, setFromId] = useState('');
  const [toId, setToId] = useState('');
  const [status, setStatus] = useState('');
  const [bodyArea, setBodyArea] = useState('');
  const [muscle, setMuscle] = useState('');
  const [wipeAllOpen, setWipeAllOpen] = useState(false);
  const [wipeFilteredOpen, setWipeFilteredOpen] = useState(false);
  const [wipeCount, setWipeCount] = useState(0);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deleteId, setDeleteId] = useState('');

  const meta = useQuery({
    queryKey: queryKeys.admin.exerciseImport(search),
    queryFn: async () => (await api.get<{ data: Meta }>('/admin/exercise-library-import', { params: { q: search } })).data.data,
    refetchInterval: (query) => (query.state.data?.progress.active ? 5000 : false),
  });
  const progress = meta.data?.progress;
  const busy = progress?.active === true;
  const refresh = () => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.exerciseImport('').slice(0, 2) });

  const run = useMutation({
    mutationFn: async (job: { url: string; body?: object }) => (await api.post<{ data: { message: string } }>(job.url, job.body ?? {})).data.data,
    onSuccess: (data) => { toast({ title: data.message, status: 'success' }); setRangeOpen(false); setWipeAllOpen(false); setWipeFilteredOpen(false); refresh(); },
    onError: (error) => toast({ title: t('admin.exercise_library_import.library_job_failed'), body: axiosMessage(error), status: 'danger' }),
  });
  const preview = useMutation({
    mutationFn: async (wipeAll: boolean) => (await api.get<{ data: { count: number } }>('/admin/exercise-library-import/wipe-preview', { params: { wipe_all: wipeAll ? 1 : 0, active_status: status, body_area: bodyArea, target_muscle: muscle } })).data.data.count,
    onSuccess: (count, wipeAll) => { setWipeCount(count); if (wipeAll) setWipeAllOpen(true); else setWipeFilteredOpen(true); },
  });
  const remove = useMutation({
    mutationFn: async () => (await api.delete<{ data: { name: string } }>('/admin/exercise-library-import/exercises', { data: { exercise_id: deleteId } })).data.data,
    onSuccess: (data) => { toast({ title: t('admin.exercise_library_import.exercise_deleted'), body: `${data.name} and its attachments were removed.`, status: 'success' }); setDeleteOpen(false); setDeleteId(''); refresh(); },
    onError: (error) => toast({ title: t('admin.exercise_library_import.cannot_delete_exercise'), body: axiosMessage(error), status: 'danger' }),
  });
  const metaFailed = meta.isError && meta.data === undefined;
  const header = <PageHeader title={t('admin.exercise_library_import.exercise_library_import')} subtitle={t('admin.exercise_library_import.queue_excel_library_imports_attach_missing_covers_or')} />;

  if (metaFailed && !deleteOpen) {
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

      {progress?.active ? (
        <div role="status" aria-live="polite" aria-label={`${progress.label} progress`} className="flex flex-col gap-2">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span>{progress.label}</span>
            <span>
              <strong>{progress.percent}%</strong>
              {progress.total > 0 ? t('admin.exercise_library_import.processed_total_jobs', { processed: progress.processed, total: progress.total }) : ''}
            </span>
          </div>
        </div>
      ) : null}

      <SettingsSection
        title={t('admin.exercise_library_import.import_actions')}
        description={t('admin.exercise_library_import.import_admin_library_exercises_from_public')}
      >
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="primary" type="button" disabled={busy || run.isPending} onClick={() => run.mutate({ url: '/admin/exercise-library-import' })} busy={run.isPending} busyLabel={t('admin.exercise_library_import.queuing')}>{t('admin.exercise_library_import.import_all')}</Button>
          <Button type="button" variant="secondary" disabled={busy || run.isPending} onClick={() => setRangeOpen(true)}>{t('admin.exercise_library_import.import_range')}</Button>
          <Button variant="secondary" type="button" disabled={busy || run.isPending} onClick={() => run.mutate({ url: '/admin/exercise-library-import/backfill' })} busy={run.isPending} busyLabel={t('admin.exercise_library_import.queuing')}>{t('admin.exercise_library_import.attach_missing_images')}</Button>
        </div>
      </SettingsSection>

      <SettingsSection
        title={t('admin.exercise_library_import.delete_library')}
        description={t('admin.exercise_library_import.remove_exercises_and_their_attachments_from')}
      >
        <div className="flex flex-col gap-3">
          <div className="grid gap-3 md:grid-cols-3">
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
              options={[{ value: '', label: t('admin.exercise_library_import.any') }, ...(meta.data?.body_areas ?? []).map((area) => ({ value: area, label: area }))]}
              onChange={setBodyArea}
            />
            <FilterSelect
              label={t('admin.exercise_library_import.target_muscle')}
              value={muscle}
              options={[{ value: '', label: t('admin.exercise_library_import.any') }, ...(meta.data?.target_muscles ?? []).map((item) => ({ value: item, label: item }))]}
              onChange={setMuscle}
            />
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="danger" disabled={busy} onClick={() => preview.mutate(true)}>{t('admin.exercise_library_import.wipe_all')}</Button>
            <Button type="button" variant="danger" disabled={busy} onClick={() => preview.mutate(false)}>{t('admin.exercise_library_import.wipe_matching_filters')}</Button>
            <Button type="button" variant="secondary" disabled={busy} onClick={() => setDeleteOpen(true)}>{t('admin.exercise_library_import.delete_by_name')}</Button>
          </div>
        </div>
      </SettingsSection>

      <FormModal
        title={t('admin.exercise_library_import.import_exercise_range')}
        subtitle={t('admin.exercise_library_import.use_excel_exercise_id_values_not_backend_ids')}
        dialogId="library-import-range"
        open={rangeOpen}
        locked={run.isPending}
        busy={run.isPending}
        busyLabel={t('admin.exercise_library_import.queuing')}
        submitLabel={t('admin.exercise_library_import.queue_import')}
        onClose={() => setRangeOpen(false)}
        onSubmit={() => run.mutate({ url: '/admin/exercise-library-import', body: { from_source_id: Number(fromId), to_source_id: Number(toId) } })}
      >
        <div className="grid gap-3 md:grid-cols-2">
          <Field id="library-import-from" label={t('admin.exercise_library_import.from_exercise_id')} required>
            <Input id="library-import-from" type="number" min={1} required value={fromId} onChange={(event) => setFromId(event.target.value)} />
          </Field>
          <Field id="library-import-to" label={t('admin.exercise_library_import.to_exercise_id')} required>
            <Input id="library-import-to" type="number" min={1} required value={toId} onChange={(event) => setToId(event.target.value)} />
          </Field>
        </div>
      </FormModal>

      <ConfirmModal title={t('admin.exercise_library_import.wipe_all_exercises')} subtitle={t('admin.exercise_library_import.wipe_count_exercises_can_be_deleted_session_linked', { wipe_count: wipeCount.toLocaleString() })} dialogId="wipe-all-library" open={wipeAllOpen} locked={run.isPending} onClose={() => setWipeAllOpen(false)} onConfirm={() => run.mutate({ url: '/admin/exercise-library-import/wipe', body: { wipe_all: true } })} confirmLabel={t('admin.exercise_library_import.wipe_all')} busy={run.isPending} busyLabel={t('admin.exercise_library_import.queuing')} confirmDisabled={run.isPending} variant="alert">
        <p>{t('admin.exercise_library_import.this_queues_a_delete_of_every_exercise_that')}</p>
      </ConfirmModal>

      <ConfirmModal title={t('admin.exercise_library_import.wipe_matching_exercises')} subtitle={`${wipeCount.toLocaleString()} exercises match these filters.`} dialogId="wipe-filtered-library" open={wipeFilteredOpen} locked={run.isPending} onClose={() => setWipeFilteredOpen(false)} onConfirm={() => run.mutate({ url: '/admin/exercise-library-import/wipe', body: { wipe_all: false, active_status: status, body_area: bodyArea, target_muscle: muscle } })} confirmLabel={t('admin.exercise_library_import.wipe_matching')} busy={run.isPending} busyLabel={t('admin.exercise_library_import.queuing')} confirmDisabled={run.isPending} variant="alert">
        <p>{t('admin.exercise_library_import.session_linked_rows_are_kept')}</p>
      </ConfirmModal>

      <FormModal
        title={t('admin.exercise_library_import.delete_by_name')}
        dialogId="delete-movement-by-name"
        open={deleteOpen}
        locked={remove.isPending}
        busy={remove.isPending}
        submitLabel={t('admin.exercise_library_import.delete')}
        onClose={() => setDeleteOpen(false)}
        onSubmit={() => remove.mutate()}
      >
        <div className="flex flex-col gap-3">
          <Field id="delete-by-name-search" label={t('admin.exercise_library_import.search')}>
            <Input id="delete-by-name-search" value={search} onChange={(event) => setSearch(event.target.value)} />
          </Field>
          {metaFailed ? (
            <ErrorState size="compact" onRetry={() => void meta.refetch()} retrying={meta.isFetching} />
          ) : (
            <Field id="delete-by-name-movement" label={t('admin.exercise_library_import.exercise')} required>
              <Select id="delete-by-name-movement" required value={deleteId} onChange={(event) => setDeleteId(event.target.value)}>
                <option value="">{t('admin.exercise_library_import.select_an_exercise')}</option>
                {(meta.data?.exercises ?? []).map((exercise) => <option key={exercise.id} value={exercise.id}>{exercise.name}</option>)}
              </Select>
            </Field>
          )}
        </div>
      </FormModal>
    </Page>
  );
}
