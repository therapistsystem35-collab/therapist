import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Progress = { active: boolean; percent: number; processed: number; total: number; label: string; kind: string };
type Meta = {
  progress: Progress;
  body_areas: string[];
  target_muscles: string[];
  exercises: Array<{ id: string; name: string }>;
};

export function ExerciseLibraryImportPage() {
  usePageMeta({ title: 'Exercise library import', breadcrumbs: [{ url: null, label: 'Library import' }] });
  usePageStyles({ bundles: adminBundleStyles('ExerciseLibraryImport') });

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
  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['admin', 'exercise-import'] });

  const run = useMutation({
    mutationFn: async (job: { url: string; body?: object }) => (await api.post<{ data: { message: string } }>(job.url, job.body ?? {})).data.data,
    onSuccess: (data) => { toast({ title: data.message, status: 'success' }); setRangeOpen(false); setWipeAllOpen(false); setWipeFilteredOpen(false); refresh(); },
    onError: (error) => toast({ title: 'Library job failed', body: messageOf(error), status: 'danger' }),
  });
  const preview = useMutation({
    mutationFn: async (wipeAll: boolean) => (await api.get<{ data: { count: number } }>('/admin/exercise-library-import/wipe-preview', { params: { wipe_all: wipeAll ? 1 : 0, active_status: status, body_area: bodyArea, target_muscle: muscle } })).data.data.count,
    onSuccess: (count, wipeAll) => { setWipeCount(count); if (wipeAll) setWipeAllOpen(true); else setWipeFilteredOpen(true); },
  });
  const remove = useMutation({
    mutationFn: async () => (await api.delete<{ data: { name: string } }>('/admin/exercise-library-import/exercises', { data: { exercise_id: deleteId } })).data.data,
    onSuccess: (data) => { toast({ title: 'Exercise deleted', body: `${data.name} and its attachments were removed.`, status: 'success' }); setDeleteOpen(false); setDeleteId(''); refresh(); },
    onError: (error) => toast({ title: 'Cannot delete exercise', body: messageOf(error), status: 'danger' }),
  });

  return (
    <PageFrame>
      <div className="tm-settings-page">
        <AdminPageHeader title="Exercise library import - react" subtitle="Queue Excel library imports, attach missing covers, or wipe library rows. Progress updates while this page is open." />

        {progress?.active && (
          <div className="tm-exercise-import-queue-progress" role="status" aria-live="polite" aria-label={`${progress.label} progress`}>
            <div className="tm-exercise-import-queue-progress__meta">
              <span className="tm-exercise-import-queue-progress__label">{progress.label}</span>
              <span className="tm-exercise-import-queue-progress__stats"><strong className="tm-exercise-import-queue-progress__percent">{progress.percent}%</strong>{progress.total > 0 ? ` — ${progress.processed}/${progress.total} jobs` : ''}</span>
            </div>
            <div className="tm-exercise-import-queue-progress__track">
              <div className="tm-exercise-import-queue-progress__fill tm-exercise-import-queue-progress__fill--active" style={{ width: `${progress.percent}%` }} />
            </div>
          </div>
        )}

        <section className="tm-settings-grid" aria-label="Exercise library import">
          <div className="tm-settings-column">
            <article className="tm-settings-card">
              <header className="tm-settings-card__head"><h2 className="tm-settings-card__title">Import actions</h2></header>
              <div className="tm-settings-card__body">
                <p className="tm-settings-card__subtitle">Import Admin Library exercises from <code>public/data/exercises/exercises.xlsx</code> and attach matching animated WebP covers. Already imported Excel ids are skipped. Use Attach missing images if covers failed during a prior import.</p>
                <div className="tm-settings-card__actions">
                  <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" disabled={busy || run.isPending} onClick={() => run.mutate({ url: '/admin/exercise-library-import' })}><BusyButton busy={run.isPending} idleLabel="Import all" busyLabel="Queuing…" /></button>
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" disabled={busy || run.isPending} onClick={() => setRangeOpen(true)}><span className="pcd-btn__label">Import range</span></button>
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" disabled={busy || run.isPending} onClick={() => run.mutate({ url: '/admin/exercise-library-import/backfill' })}><BusyButton busy={run.isPending} idleLabel="Attach missing images" busyLabel="Queuing…" /></button>
                </div>
              </div>
            </article>

            <article className="tm-settings-card">
              <header className="tm-settings-card__head"><h2 className="tm-settings-card__title">Delete library</h2></header>
              <div className="tm-settings-card__body">
                <p className="tm-settings-card__subtitle">Remove exercises and their attachments from the database and object storage. Exercises linked to workout sessions are always skipped.</p>
                <div className="tm-grid">
                  <div className="tm-field"><label className="tm-label" htmlFor="wipe-active-status">Status</label>
                    <select id="wipe-active-status" className="tm-input" value={status} onChange={(event) => setStatus(event.target.value)}><option value="">Any</option><option value="active">Active</option><option value="inactive">Inactive</option></select>
                  </div>
                  <div className="tm-field"><label className="tm-label" htmlFor="wipe-body-area">Body area</label>
                    <select id="wipe-body-area" className="tm-input" value={bodyArea} onChange={(event) => setBodyArea(event.target.value)}><option value="">Any</option>{(meta.data?.body_areas ?? []).map((area) => <option key={area} value={area}>{area}</option>)}</select>
                  </div>
                  <div className="tm-field"><label className="tm-label" htmlFor="wipe-target-muscle">Target muscle</label>
                    <select id="wipe-target-muscle" className="tm-input" value={muscle} onChange={(event) => setMuscle(event.target.value)}><option value="">Any</option>{(meta.data?.target_muscles ?? []).map((item) => <option key={item} value={item}>{item}</option>)}</select>
                  </div>
                </div>
                <div className="tm-settings-card__actions">
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit" disabled={busy} onClick={() => preview.mutate(true)}><span className="pcd-btn__label">Wipe all</span></button>
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit" disabled={busy} onClick={() => preview.mutate(false)}><span className="pcd-btn__label">Wipe matching filters</span></button>
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" disabled={busy} onClick={() => setDeleteOpen(true)}><span className="pcd-btn__label">Delete by name</span></button>
                </div>
              </div>
            </article>
          </div>
        </section>

        <FormModal title="Import exercise range" subtitle="Use Excel exerciseId values (not backend ids). Matching WebP covers are attached automatically." dialogId="admin-exercise-import-range" open={rangeOpen} locked={run.isPending} onClose={() => setRangeOpen(false)}>
          <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; run.mutate({ url: '/admin/exercise-library-import', body: { from_source_id: Number(fromId), to_source_id: Number(toId) } }); }}>
            <div className="tm-grid">
              <div className="tm-field"><label className="tm-label" htmlFor="admin-import-from-source-id">From exercise id <span className="tm-required">*</span></label><input id="admin-import-from-source-id" type="number" min={1} required className="tm-input" value={fromId} onChange={(event) => setFromId(event.target.value)} /></div>
              <div className="tm-field"><label className="tm-label" htmlFor="admin-import-to-source-id">To exercise id <span className="tm-required">*</span></label><input id="admin-import-to-source-id" type="number" min={1} required className="tm-input" value={toId} onChange={(event) => setToId(event.target.value)} /></div>
            </div>
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setRangeOpen(false)}>Cancel</button>
              <button type="submit" className="tm-btn tm-btn--primary" disabled={run.isPending}><BusyButton busy={run.isPending} idleLabel="Queue import" busyLabel="Queuing…" /></button>
            </div>
          </form>
        </FormModal>

        <ConfirmModal title="Wipe all exercises?" subtitle={`${wipeCount.toLocaleString()} exercises can be deleted. Session-linked rows are kept.`} dialogId="wipe-all" open={wipeAllOpen} locked={run.isPending} onClose={() => setWipeAllOpen(false)} footer={
          <><button type="button" className="tm-btn tm-btn--cancel" onClick={() => setWipeAllOpen(false)}>Cancel</button><button type="button" className="tm-btn tm-btn--danger" disabled={run.isPending} onClick={() => run.mutate({ url: '/admin/exercise-library-import/wipe', body: { wipe_all: true } })}><BusyButton busy={run.isPending} idleLabel="Wipe all" busyLabel="Queuing…" /></button></>
        }><p className="tm-confirm-text">This queues a delete of every exercise that is not used in a workout session.</p></ConfirmModal>

        <ConfirmModal title="Wipe matching exercises?" subtitle={`${wipeCount.toLocaleString()} exercises match these filters.`} dialogId="wipe-filtered" open={wipeFilteredOpen} locked={run.isPending} onClose={() => setWipeFilteredOpen(false)} footer={
          <><button type="button" className="tm-btn tm-btn--cancel" onClick={() => setWipeFilteredOpen(false)}>Cancel</button><button type="button" className="tm-btn tm-btn--danger" disabled={run.isPending} onClick={() => run.mutate({ url: '/admin/exercise-library-import/wipe', body: { wipe_all: false, active_status: status, body_area: bodyArea, target_muscle: muscle } })}><BusyButton busy={run.isPending} idleLabel="Wipe matching" busyLabel="Queuing…" /></button></>
        }><p className="tm-confirm-text">Session-linked rows are kept.</p></ConfirmModal>

        <FormModal title="Delete by name" dialogId="delete-exercise-by-name" open={deleteOpen} locked={remove.isPending} onClose={() => setDeleteOpen(false)}>
          <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; remove.mutate(); }}>
            <label className="tm-label" htmlFor="delete-by-name-search">Search</label>
            <input id="delete-by-name-search" className="tm-input" value={search} onChange={(event) => setSearch(event.target.value)} />
            <label className="tm-label" htmlFor="delete-by-name-exercise">Exercise</label>
            <select id="delete-by-name-exercise" className="tm-input" required value={deleteId} onChange={(event) => setDeleteId(event.target.value)}>
              <option value="">Select an exercise…</option>
              {(meta.data?.exercises ?? []).map((exercise) => <option key={exercise.id} value={exercise.id}>{exercise.name}</option>)}
            </select>
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setDeleteOpen(false)}>Cancel</button>
              <button type="submit" className="tm-btn tm-btn--danger" disabled={remove.isPending}>Delete</button>
            </div>
          </form>
        </FormModal>
      </div>
    </PageFrame>
  );
}

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? '');
}
