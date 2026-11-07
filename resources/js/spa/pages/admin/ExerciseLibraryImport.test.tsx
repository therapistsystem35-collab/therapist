// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { LibraryImportPage } from '../../lib/api/admin/exercises';
import { ExerciseLibraryImportPage } from './ExerciseLibraryImport';

const IMPORT = '/admin/exercise-library-import';

function meta(extra: Partial<LibraryImportPage> = {}): { data: LibraryImportPage } {
  return {
    data: {
      progress: { active: false, percent: 0, processed: 0, total: 0, label: '', kind: '' },
      body_areas: ['Knee', 'Back'],
      target_muscles: ['Quadriceps'],
      exercises: [{ id: 'x1', name: 'Wall squat' }],
      ...extra,
    },
  };
}

const job = (kind: string) => ({ data: { kind, queued: 10, jobs: 2 } });

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<ExerciseLibraryImportPage />, { path: '/admin-dashboard/exercise-library-import', panel: 'admin', routes: { [`GET ${IMPORT}`]: meta(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => byLabel(page.root, 'Body area')?.querySelector('option[value="Knee"]'), 'the import page');
  return page;
}

describe('ExerciseLibraryImportPage', () => {
  it('queues the full import and the cover backfill', async () => {
    const page = await loaded({ [`POST ${IMPORT}`]: job('import'), [`POST ${IMPORT}/backfill`]: job('backfill') });

    await press(byRole(page.root, 'button', 'Import all'));
    await waitFor(() => page.api.calls(`POST ${IMPORT}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${IMPORT}`))).toEqual({});

    await press(byRole(page.root, 'button', 'Attach missing images'));
    await waitFor(() => page.api.calls(`POST ${IMPORT}/backfill`).length === 1);
  });

  it('queues a range of Excel ids', async () => {
    const page = await loaded({ [`POST ${IMPORT}`]: job('import') });

    await press(byRole(page.root, 'button', 'Import range'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await typeInto(byLabel(dialog, /^From exercise id/), '10');
    await typeInto(byLabel(dialog, /^To exercise id/), '20');
    await press(byRole(dialog, 'button', 'Queue import'));

    await waitFor(() => page.api.calls(`POST ${IMPORT}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${IMPORT}`))).toEqual({ from_source_id: 10, to_source_id: 20 });
  });

  it('counts what a filtered wipe deletes before queuing it', async () => {
    const page = await loaded({ [`GET ${IMPORT}/wipe-preview`]: { data: { count: 37 } }, [`POST ${IMPORT}/wipe`]: job('wipe') });

    await choose(byLabel(page.root, 'Body area'), 'Knee');
    await press(byRole(page.root, 'button', 'Wipe matching filters'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, '37 exercises match these filters.')).toBe(true);
    expect(page.api.last(`GET ${IMPORT}/wipe-preview`)?.params).toEqual({ wipe_all: 0, active_status: '', body_area: 'Knee', target_muscle: '' });
    await press(byRole(dialog, 'button', 'Wipe matching'));

    await waitFor(() => page.api.calls(`POST ${IMPORT}/wipe`).length === 1);
    expect(bodyOf(page.api.last(`POST ${IMPORT}/wipe`))).toEqual({ wipe_all: false, active_status: '', body_area: 'Knee', target_muscle: '' });
  });

  it('deletes one exercise by name', async () => {
    const page = await loaded({ [`DELETE ${IMPORT}/exercises`]: { data: { deleted: true, name: 'Wall squat' } } });

    await press(byRole(page.root, 'button', 'Delete by name'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await choose(byLabel(dialog, /^Exercise/), 'x1');
    await press(byRole(dialog, 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${IMPORT}/exercises`).length === 1);
    expect(bodyOf(page.api.last(`DELETE ${IMPORT}/exercises`))).toEqual({ exercise_id: 'x1' });
  });

  it('shows a running job and holds every action until it ends', async () => {
    const page = await open({ [`GET ${IMPORT}`]: meta({ progress: { active: true, percent: 40, processed: 4, total: 10, label: 'Importing exercises', kind: 'import' } }) });

    await waitFor(() => byRole(page.root, 'status', 'Importing exercises progress'));
    expect(hasText(page.root, '40% — 4/10 jobs')).toBe(true);
    expect(byRole(page.root, 'button', 'Import all')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Wipe all')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'progressbar', 'Importing exercises')?.getAttribute('aria-valuenow')).toBe('40');
  });

  it('keeps the wipe actions in their own section, apart from deleting one exercise', async () => {
    const page = await loaded();

    const danger = byRole(page.root, 'heading', 'Delete library')?.closest('section');
    expect(danger).not.toBeNull();
    expect(byRole(danger!, 'button', 'Wipe all')).not.toBeNull();
    expect(byRole(danger!, 'button', 'Wipe matching filters')).not.toBeNull();
    expect(byRole(danger!, 'button', 'Delete by name')).toBeNull();
    expect(byRole(page.root, 'button', 'Delete by name')).not.toBeNull();
  });

  it('retries a failed load', async () => {
    const page = await open({ [`GET ${IMPORT}`]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(`GET ${IMPORT}`, meta());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'button', 'Import all'));
  });
});
