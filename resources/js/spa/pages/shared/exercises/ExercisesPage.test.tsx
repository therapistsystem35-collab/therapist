// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, type Handler, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AdminExerciseCard } from '../../../lib/api/admin/exercises';
import type { PhysioExerciseCard, PhysioExerciseCatalog } from '../../../lib/api/physio/exercises';
import { ExercisesPage } from './ExercisesPage';

const catalog: PhysioExerciseCatalog = {
  body_areas: [{ value: 'knee', label: 'Knee' }, { value: 'back', label: 'Back' }],
  target_muscles: [{ value: 'quads', label: 'Quadriceps' }],
  difficulties: [{ value: 'easy', label: 'Easy' }],
  legacy: {},
  not_specified: 'Not specified',
};

const card = (id: string, name: string, extra: Partial<PhysioExerciseCard> = {}): PhysioExerciseCard => ({
  id,
  name,
  is_active: true,
  is_default: false,
  body_area: 'knee',
  target_munscle: 'quads',
  difficulety_klevel: 'easy',
  equipment_needed: '',
  video_url: '',
  cover_url: null,
  is_own: true,
  can_toggle_active: true,
  can_edit: true,
  can_pin: true,
  can_delete: true,
  is_pinned: false,
  library_label: null,
  library_label_text: null,
  ...extra,
});

const mine = card('e1', 'Wall squat');
const stock = card('d1', 'Bridge', { is_default: true, is_own: false, can_edit: false, can_delete: false });

function physioList(rows: PhysioExerciseCard[], page = 1, hasMore = false) {
  return { data: rows, meta: { total: 3, per_page: 2, current_page: page, has_more: hasMore }, stats: { total: 3, myCustom: 1, defaultLibrary: 2 }, pinned_count: 0, catalog };
}

const PHYSIO = '/physio/exercises';

const openPhysio = (routes: Record<string, Handler> = {}) =>
  renderPage(<ExercisesPage panel="physio" />, { path: '/physio-dashboard/exercises', routes: { [`GET ${PHYSIO}`]: physioList([mine, stock]), ...routes } });

async function physio(routes: Record<string, Handler> = {}) {
  const page = await openPhysio(routes);
  await waitFor(() => hasText(page.root, 'Wall squat'), 'the exercises');
  return page;
}

const editOf = (root: HTMLElement) => byRole(root, 'button', 'Edit');

describe('ExercisesPage (physio)', () => {
  it('lists own and library exercises with the source counts', async () => {
    const page = await physio();

    expect(page.api.last(`GET ${PHYSIO}`)?.params).toEqual({ page: 1, q: '', library_source: 'all', body_area: '', target_muscle: '', difficulty: '', active_status: 'active', sort: 'name' });
    expect((byLabel(page.root, 'Library source') as HTMLSelectElement).value).toBe('all');
    expect(hasText(page.root, 'Quadriceps · Knee · Easy')).toBe(true);
    expect(hasText(page.root, 'Mine')).toBe(true);
    expect(hasText(page.root, 'Library')).toBe(true);
  });

  it('shows the skeleton cover for exercises without an image', async () => {
    const page = await physio();

    const placeholders = [...page.root.querySelectorAll<HTMLImageElement>('img[src="/Images/exercise-cover-placeholder.jpg"]')];
    expect(placeholders).toHaveLength(2);
    expect(placeholders.every((image) => image.alt !== '')).toBe(true);
  });

  it('filters by source and body area, and clears the filters', async () => {
    const page = await physio();

    await choose(byLabel(page.root, 'Library source'), 'mine');
    await waitFor(() => page.api.last(`GET ${PHYSIO}`)?.params?.library_source === 'mine');
    // The filter options come with the list, so they are back only once the new page has loaded.
    await waitFor(() => byLabel(page.root, 'Body area')?.querySelector('option[value="back"]'), 'the body area options');
    await choose(byLabel(page.root, 'Body area'), 'back');
    await waitFor(() => page.api.last(`GET ${PHYSIO}`)?.params?.body_area === 'back');

    // Clear waits while the list is fetching.
    await press(await waitFor(() => { const clear = byRole(page.root, 'button', /^Clear( filters)?$/); return clear && !clear.hasAttribute('disabled') ? clear : null; }, 'the Clear button'));
    expect((byLabel(page.root, 'Body area') as HTMLSelectElement).value).toBe('');
    expect((byLabel(page.root, 'Library source') as HTMLSelectElement).value).toBe('all');
    expect(byRole(page.root, 'button', /^Clear( filters)?$/)).toBeNull();
  });

  it('loads more and keeps the first page', async () => {
    const page = await physio({ [`GET ${PHYSIO}`]: (request: RecordedRequest) => (request.params?.page === 2 ? physioList([card('e3', 'Lunge')], 2) : physioList([mine, stock], 1, true)) });

    await press(byRole(page.root, 'button', 'Load more'));

    await waitFor(() => hasText(page.root, 'Lunge'));
    expect(hasText(page.root, 'Wall squat')).toBe(true);
    expect(byRole(page.root, 'button', 'Load more')).toBeNull();
  });

  it('creates an exercise from the form', async () => {
    const page = await physio({ [`POST ${PHYSIO}`]: { data: { id: 'e9', name: 'Step up', warning: null } } });

    await press(byRole(page.root, 'button', 'New exercise'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Create exercise/));
    await typeInto(byLabel(dialog, /^Name/), 'Step up');
    await choose(byLabel(dialog, /^Body area/), 'knee');
    await press(byRole(dialog, 'button', 'Create exercise'));

    await waitFor(() => page.api.calls(`POST ${PHYSIO}`).length === 1);
    const body = page.api.last(`POST ${PHYSIO}`)?.data as FormData;
    expect(body.get('name')).toBe('Step up');
    expect(body.get('body_area')).toBe('knee');
  });

  it('keeps the form open with a 422', async () => {
    const page = await physio({ [`POST ${PHYSIO}`]: invalid({ name: ['The name has already been taken.'] }) });

    await press(byRole(page.root, 'button', 'New exercise'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Create exercise/));
    await typeInto(byLabel(dialog, /^Name/), 'Wall squat');
    await press(byRole(dialog, 'button', 'Create exercise'));

    await waitFor(() => hasText(dialog, 'The name has already been taken.'));
  });

  it('loads an exercise into the edit form and saves it', async () => {
    const detail = { ...mine, desc: '', instructions: '', body_area_label: 'Knee', difficulty_label: 'Easy', target_muscle_label: 'Quadriceps', instruction_steps: [], documents: [], legacy: {}, catalog, edit: { name: 'Wall squat', desc: 'Back flat on the wall', instructions: '', video_url: '', target_munscle: 'quads', body_area: 'knee', difficulety_klevel: 'easy', equipment_needed: '', is_active: true } };
    const page = await physio({ [`GET ${PHYSIO}/e1`]: { data: detail }, [`PUT ${PHYSIO}/e1`]: { data: { name: 'Wall sit' } } });

    await press(editOf(page.root));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Edit exercise/));
    expect((byLabel(dialog, /^Description/) as HTMLTextAreaElement).value).toBe('Back flat on the wall');
    await typeInto(byLabel(dialog, /^Name/), 'Wall sit');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.calls(`PUT ${PHYSIO}/e1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${PHYSIO}/e1`))).toMatchObject({ name: 'Wall sit', body_area: 'knee', is_active: true });
  });

  it('hides a library exercise, and pins one from its menu', async () => {
    const page = await physio({
      [`POST ${PHYSIO}/d1/active`]: { data: { default_count: 1, custom_count: 0, total: 1, library_mode_changed: false } },
      [`POST ${PHYSIO}/e1/pin`]: { data: { is_pinned: true, pinned_count: 1 } },
    });

    await press(byRole(page.root, 'button', 'Deactivate'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/d1/active`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/d1/active`))).toEqual({ is_active: false });

    // The first "Exercise actions" menu is the page header's; the row menu comes after it.
    await key(allByRole(page.root, 'button', 'Exercise actions')[1], 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Pin')));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/e1/pin`).length === 1);
  });

  it('deactivates picked exercises, or every match after counting them', async () => {
    const change = { default_count: 1, custom_count: 1, total: 2, library_mode_changed: false };
    const page = await physio({
      [`POST ${PHYSIO}/active`]: { data: change },
      [`POST ${PHYSIO}/active/preview`]: { data: change },
      [`POST ${PHYSIO}/active/filter`]: { data: change },
    });

    await press(byRole(page.root, 'button', 'Select'));
    await press(byRole(page.root, 'checkbox', 'Select Wall squat'));
    await press(byRole(page.root, 'checkbox', 'Select Bridge'));
    await press(byRole(byRole(page.root, 'toolbar', 'Selected exercises')!, 'button', 'Deactivate'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/active`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/active`))).toEqual({ ids: ['e1', 'd1'], is_active: false });

    await press(byRole(page.root, 'button', 'Deactivate all matching filters'));
    const dialog = await waitFor(() => (hasText(page.root, 'This deactivates 2 exercises.') ? byRole(page.root, 'alertdialog') : null), 'the count');
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/active/preview`))).toMatchObject({ library_source: 'all', active_status: 'active', is_active: false });
    await press(byRole(dialog, 'button', 'Deactivate'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/active/filter`).length === 1);
  });

  it('shows the table view, and explains an empty library', async () => {
    const page = await physio();
    await press(byRole(page.root, 'radio', 'Table'));
    expect(byRole(page.root, 'table')).not.toBeNull();
    page.unmount();

    const empty = await openPhysio({ [`GET ${PHYSIO}`]: { ...physioList([]), stats: { total: 0, myCustom: 0, defaultLibrary: 0 } } });
    await waitFor(() => hasText(empty.root, 'Create your first exercise using the New Exercise button.'));
  });
});

const ADMIN = '/admin/exercises';

const adminCard = (id: string, name: string, extra: Partial<AdminExerciseCard> = {}): AdminExerciseCard => ({
  id,
  name,
  is_active: true,
  is_default: true,
  body_area: 'Knee',
  target_munscle: 'Quadriceps',
  difficulety_klevel: 'Easy',
  equipment_needed: 'Band',
  video_url: '',
  cover_url: null,
  images_count: 2,
  documents_count: 2,
  can_delete: true,
  creater_owner_label: null,
  ...extra,
});

const adminList = {
  data: [adminCard('a1', 'Clamshell')],
  meta: { total: 1, per_page: 24, current_page: 1, has_more: false },
  stats: { total: 120, active: 110, inactive: 10, default_library: 100, with_images: 90, without_images: 30 },
  filterOptions: { body_areas: ['Knee'], difficulties: ['Easy'], target_muscles: ['Quadriceps'] },
};

const adminOptions = { data: { body_areas: [{ value: 'Knee', label: 'Knee' }], target_muscles: [], difficulties: [], therapists: [{ id: 't1', label: 'Dr. Maya Saab' }], not_specified: 'Not specified' } };

describe('ExercisesPage (admin)', () => {
  const open = (routes: Record<string, Handler> = {}) =>
    renderPage(<ExercisesPage panel="admin" />, { path: '/admin-dashboard/exercises', panel: 'admin', routes: { [`GET ${ADMIN}`]: adminList, [`GET ${ADMIN}/options`]: adminOptions, ...routes } });

  it('shows the library stats and filters by library type', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Clamshell'));

    expect(hasText(page.root, 'Total exercises120')).toBe(true);
    expect(hasText(page.root, 'Showing 1 displayed · 1 match filters · 120 total in library')).toBe(true);
    expect(hasText(page.root, 'Equipment: Band')).toBe(true);

    await choose(byLabel(page.root, 'Library type'), 'custom');
    await waitFor(() => page.api.last(`GET ${ADMIN}`)?.params?.default_filter === 'custom');
    expect(byRole(page.root, 'button', /^Clear( filters)?$/)).not.toBeNull();
  });

  it('adds an exercise owned by a therapist', async () => {
    const page = await open({ [`POST ${ADMIN}`]: { data: { id: 'a9' } } });
    await waitFor(() => hasText(page.root, 'Clamshell'));

    await press(byRole(page.root, 'button', 'Add exercise'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Add exercise/));
    await typeInto(byLabel(dialog, /^Name/), 'Side plank');
    await press(byRole(dialog, 'radio', 'Therapist'));
    await choose(byLabel(dialog, /^Therapist/), 't1');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.calls(`POST ${ADMIN}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${ADMIN}`))).toMatchObject({ name: 'Side plank', creater_type: 'therapist', creater_therapist_id: 't1', is_default: false });
  });

  it('says when nothing matches the filters', async () => {
    const page = await open({ [`GET ${ADMIN}`]: { ...adminList, data: [], meta: { ...adminList.meta, total: 0 } } });

    await waitFor(() => hasText(page.root, 'No exercises match'));
  });
});
