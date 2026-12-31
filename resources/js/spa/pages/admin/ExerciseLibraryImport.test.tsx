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
      body_areas: [{ value: 'knee', label: 'Knee' }, { value: 'back', label: 'Back' }],
      target_muscles: [{ value: 'quads', label: 'Quadriceps' }],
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
  await waitFor(() => byLabel(page.root, 'Body area')?.querySelector('option[value="knee"]'), 'the import page');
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

    await choose(byLabel(page.root, 'Body area'), 'knee');
    await press(byRole(page.root, 'button', 'Wipe matching filters'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Queue deletion of 37 exercise(s) matching your status / body area / target muscle filters')).toBe(true);
    expect(hasText(dialog, 'Attachments are removed from storage.')).toBe(true);
    expect(hasText(dialog, '37 exercise(s) and their attachments will be deleted.')).toBe(true);
    expect(byRole(dialog, 'button', 'Wipe matching')?.hasAttribute('disabled')).toBe(true);
    await typeInto(byLabel(dialog, 'Type WIPE to confirm'), 'WIPE');
    expect(page.api.last(`GET ${IMPORT}/wipe-preview`)?.params).toEqual({ wipe_all: 0, active_status: '', body_area: 'knee', target_muscle: '' });
    await press(byRole(dialog, 'button', 'Wipe matching'));

    await waitFor(() => page.api.calls(`POST ${IMPORT}/wipe`).length === 1);
    expect(bodyOf(page.api.last(`POST ${IMPORT}/wipe`))).toEqual({ wipe_all: false, active_status: '', body_area: 'knee', target_muscle: '' });
  });

  it('deletes one exercise by name', async () => {
    const page = await loaded({ [`DELETE ${IMPORT}/exercises`]: { data: { deleted: true, name: 'Wall squat' } } });

    await press(byRole(page.root, 'button', 'Delete by name'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await choose(byLabel(dialog, /^Exercise/), 'x1');
    await press(byRole(dialog, 'button', 'Review deletion'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog', 'Delete this exercise?'), 'the confirmation');
    expect(hasText(confirm, 'Delete Wall squat and its attachments?')).toBe(true);
    expect(page.api.calls(`DELETE ${IMPORT}/exercises`)).toHaveLength(0);
    await typeInto(byLabel(confirm, 'Type DELETE to confirm'), 'DELETE');
    await press(byRole(confirm, 'button', 'Delete exercise'));

    await waitFor(() => page.api.calls(`DELETE ${IMPORT}/exercises`).length === 1);
    expect(bodyOf(page.api.last(`DELETE ${IMPORT}/exercises`))).toEqual({ exercise_id: 'x1' });
  });

  it('searches the delete-by-name picker after a 300 ms pause and starts it fresh on reopen', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Delete by name'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    expect(hasText(dialog, 'Search and pick one exercise. Session-linked exercises are not listed.')).toBe(true);
    const calls = page.api.calls(`GET ${IMPORT}`).length;
    await typeInto(byLabel(dialog, 'Search'), 'wal');
    expect(page.api.calls(`GET ${IMPORT}`).length).toBe(calls);
    await waitFor(() => page.api.last(`GET ${IMPORT}`)?.params?.q === 'wal', 'the debounced search');
    expect(byLabel(dialog, 'Search')?.getAttribute('placeholder')).toBe('Type at least 2 characters…');

    await press(byRole(dialog, 'button', 'Cancel'));
    // Typing in the form counts as an unsaved change, so the modal asks before closing.
    await press(await waitFor(() => byRole(page.root, 'button', 'Discard'), 'the discard prompt'));
    await waitFor(() => byRole(page.root, 'dialog') === null, 'the closed modal');
    await press(await waitFor(() => byRole(page.root, 'button', 'Delete by name'), 'the page again'));
    const reopened = await waitFor(() => byRole(page.root, 'dialog'));
    expect((byLabel(reopened, 'Search') as HTMLInputElement).value).toBe('');
  });

  it('shows a running job and holds every action until it ends', async () => {
    const page = await open({ [`GET ${IMPORT}`]: meta({ progress: { active: true, percent: 40, processed: 4, total: 10, label: 'Importing exercises', kind: 'import' } }) });

    await waitFor(() => byRole(page.root, 'status', 'Importing exercises progress'));
    expect(hasText(page.root, '40% · 4 of 10 jobs')).toBe(true);
    expect(byRole(page.root, 'button', 'Import all')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Wipe all')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'progressbar', 'Importing exercises')?.getAttribute('aria-valuenow')).toBe('40');
  });

  it('keeps every delete action in the Danger zone card, apart from the import card', async () => {
    const page = await loaded();

    const danger = byRole(page.root, 'heading', 'Danger zone')?.closest('[data-slot="card"]') as HTMLElement | null;
    expect(danger).not.toBeNull();
    expect(byRole(danger!, 'button', 'Wipe all')).not.toBeNull();
    expect(byRole(danger!, 'button', 'Wipe matching filters')).not.toBeNull();
    expect(byRole(danger!, 'button', 'Delete by name')).not.toBeNull();
    const importCard = byRole(page.root, 'heading', 'Import')?.closest('[data-slot="card"]') as HTMLElement | null;
    expect(byRole(importCard!, 'button', 'Import all')).not.toBeNull();
    expect(byRole(importCard!, 'button', 'Wipe all')).toBeNull();
  });

  it('retries a failed load', async () => {
    const page = await open({ [`GET ${IMPORT}`]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(`GET ${IMPORT}`, meta());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'button', 'Import all'));
  });
});
