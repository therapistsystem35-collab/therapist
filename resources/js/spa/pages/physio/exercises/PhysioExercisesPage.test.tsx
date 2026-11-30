// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, type Handler, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { PhysioExerciseCard, PhysioExerciseCatalog } from '../../../lib/api/physio/exercises';
import { toast } from '../../../lib/toast/toast';
import { PhysioExercisesPage } from './PhysioExercisesPage';

vi.mock('../../../lib/toast/toast', () => ({ toast: vi.fn() }));

const catalog: PhysioExerciseCatalog = {
  body_areas: [{ value: 'knee', label: 'Knee' }, { value: 'back', label: 'Back' }],
  target_muscles: [{ value: 'quads', label: 'Quadriceps' }],
  difficulties: [{ value: 'easy', label: 'Easy' }, { value: 'expert', label: 'Expert' }],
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
const stock = card('d1', 'Bridge', { is_default: true, is_own: false, can_edit: false, can_pin: false, can_delete: false });
const idle = card('e2', 'Plank', { is_active: false });
const idleToo = card('e3', 'Side plank', { is_active: false });
const rows = [mine, stock, idle, idleToo];

const STATS = { total: 3, myCustom: 1, defaultLibrary: 2 };

function physioList(data: PhysioExerciseCard[], page = 1, hasMore = false, stats: typeof STATS | undefined = STATS) {
  return { data, meta: { total: 4, per_page: 2, current_page: page, has_more: hasMore }, ...(stats ? { stats } : {}), pinned_count: 0, catalog };
}

const PHYSIO = '/physio/exercises';
const LIST = `GET ${PHYSIO}`;
const DEFAULT_PARAMS = { page: 1, q: '', library_source: 'all', body_area: '', target_muscle: '', difficulty: '', active_status: 'active', sort: 'name', with_stats: 1 };

const openPhysio = (url = '/physio-dashboard/exercises', routes: Record<string, Handler> = {}) =>
  renderPage(<PhysioExercisesPage />, { path: url, route: '/physio-dashboard/exercises', routes: { [LIST]: physioList(rows), ...routes } });

async function physio(url?: string, routes: Record<string, Handler> = {}) {
  const page = await openPhysio(url, routes);
  await waitFor(() => hasText(page.root, 'Wall squat'), 'the exercises');
  return page;
}

const select = (root: HTMLElement) => press(byRole(root, 'button', 'Select'));
const toolbar = (root: HTMLElement) => byRole(root, 'toolbar', 'Selected exercises');
const lastParams = (page: Awaited<ReturnType<typeof physio>>) => page.api.last(LIST)?.params;

beforeEach(() => vi.mocked(toast).mockClear());

describe('PhysioExercisesPage', () => {
  it('lists own and library exercises under source tabs with library-wide counts', async () => {
    const page = await physio();

    expect(lastParams(page)).toEqual(DEFAULT_PARAMS);
    expect(byRole(page.root, 'tablist', 'Library source')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'All · 3')?.getAttribute('aria-selected')).toBe('true');
    expect(byRole(page.root, 'tab', 'My exercises · 1')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'Default library · 2')).not.toBeNull();
    expect(hasText(page.root, 'Quadriceps · Knee')).toBe(true);
    expect(hasText(page.root, 'Quadriceps · Knee · Easy')).toBe(false);
    expect(hasText(page.root, 'Easy')).toBe(true);
    expect(hasText(page.root, 'Mine')).toBe(true);
    expect(hasText(page.root, 'Library')).toBe(true);
  });

  it('asks for the stats on the first page only', async () => {
    const page = await physio(undefined, { [LIST]: (request: RecordedRequest) => (request.params?.page === 2 ? physioList([card('e9', 'Lunge')], 2, false, undefined) : physioList(rows, 1, true)) });

    await press(byRole(page.root, 'button', 'Load more'));

    await waitFor(() => hasText(page.root, 'Lunge'));
    const { with_stats: _firstPageOnly, ...secondPage } = DEFAULT_PARAMS;
    expect(page.api.last(LIST)?.params).toEqual({ ...secondPage, page: 2 });
    expect(page.api.last(LIST)?.params).not.toHaveProperty('with_stats');
    expect(hasText(page.root, 'Wall squat')).toBe(true);
    expect(byRole(page.root, 'button', 'Load more')).toBeNull();
  });

  it('keeps the counts when a filtered list comes back without them', async () => {
    const page = await physio(undefined, { [LIST]: (request: RecordedRequest) => physioList(rows, 1, false, request.params?.body_area ? undefined : STATS) });

    await choose(byLabel(page.root, 'Body area'), 'back');
    await waitFor(() => lastParams(page)?.body_area === 'back');
    await waitFor(() => hasText(page.root, 'Wall squat'));

    expect(byRole(page.root, 'tab', 'All · 3')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'My exercises · 1')).not.toBeNull();
    expect(byRole(page.root, 'tab', 'Default library · 2')).not.toBeNull();
  });

  it('switches the source tab through the URL, and restores it from a shared link', async () => {
    const page = await physio();

    await press(byRole(page.root, 'tab', 'My exercises · 1'));
    await waitFor(() => lastParams(page)?.library_source === 'mine');
    expect(page.location().search).toBe('?source=mine');

    await press(byRole(page.root, 'tab', /^All/));
    await waitFor(() => lastParams(page)?.library_source === 'all');
    expect(page.location().search).toBe('');
    page.unmount();

    const shared = await physio('/physio-dashboard/exercises?source=default&q=squat&difficulty=expert&active_status=all&sort=recent&body_area=knee&target_muscle=quads');
    expect(lastParams(shared)).toEqual({ ...DEFAULT_PARAMS, library_source: 'default', q: 'squat', difficulty: 'expert', active_status: 'all', sort: 'recent', body_area: 'knee', target_muscle: 'quads' });
    expect(byRole(shared.root, 'tab', 'Default library · 2')?.getAttribute('aria-selected')).toBe('true');
    expect((byLabel(shared.root, 'Status') as HTMLSelectElement).value).toBe('all');
    expect((byLabel(shared.root, 'Sort') as HTMLSelectElement).value).toBe('recent');
    expect((byLabel(shared.root, 'Search exercises') as HTMLInputElement).value).toBe('squat');
  });

  it('filters by difficulty, status and sort, searches after a pause, and clears the filters', async () => {
    const page = await physio('/physio-dashboard/exercises?source=mine');

    await choose(byLabel(page.root, 'Difficulty'), 'expert');
    await waitFor(() => lastParams(page)?.difficulty === 'expert');
    await choose(byLabel(page.root, 'Status'), 'inactive');
    await waitFor(() => lastParams(page)?.active_status === 'inactive');
    await choose(byLabel(page.root, 'Sort'), 'recent');
    await waitFor(() => lastParams(page)?.sort === 'recent');
    await typeInto(byLabel(page.root, 'Search exercises'), 'plank');
    await waitFor(() => lastParams(page)?.q === 'plank');
    expect(lastParams(page)).toEqual({ ...DEFAULT_PARAMS, library_source: 'mine', difficulty: 'expert', active_status: 'inactive', sort: 'recent', q: 'plank' });
    expect(new URLSearchParams(page.location().search).get('difficulty')).toBe('expert');

    // The sort offers names and recency only.
    expect([...(byLabel(page.root, 'Sort') as HTMLSelectElement).options].map((option) => option.textContent)).toEqual(['Name A–Z', 'Recently added']);

    // Clear waits while the list is fetching; it resets the filters and keeps the source tab.
    await press(await waitFor(() => { const clear = byRole(page.root, 'button', /^Clear( filters)?$/); return clear && !clear.hasAttribute('disabled') ? clear : null; }, 'the Clear button'));
    await waitFor(() => lastParams(page)?.difficulty === '');
    expect(lastParams(page)).toEqual({ ...DEFAULT_PARAMS, library_source: 'mine' });
    expect(page.location().search).toBe('?source=mine');
    expect(byRole(page.root, 'button', /^Clear( filters)?$/)).toBeNull();
  });

  it('shows the skeleton cover for exercises without an image', async () => {
    const page = await physio();

    const placeholders = [...page.root.querySelectorAll<HTMLImageElement>('img[src="/Images/exercise-cover-placeholder.jpg"]')];
    expect(placeholders).toHaveLength(4);
    expect(placeholders.every((image) => image.alt !== '')).toBe(true);
  });

  it('puts one pin on an own card, none on a library card, and labels Deactivate', async () => {
    const page = await physio(undefined, { [`POST ${PHYSIO}/d1/active`]: { data: { default_count: 1, custom_count: 0, total: 1, library_mode_changed: false } } });

    expect(allByRole(page.root, 'button', /^Pin exercise: Wall squat$/)).toHaveLength(1);
    // The whole card is a button that opens the exercise (2f3cf57b7), so only the labelled action buttons are counted.
    expect(allByRole(page.root, 'button', /Bridge/).map((button) => button.getAttribute('aria-label')).filter((label) => label !== null)).toEqual(['Deactivate Bridge']);
    expect(byRole(page.root, 'link', 'View Bridge')).not.toBeNull();
    expect(byRole(page.root, 'link', 'View Wall squat')).not.toBeNull();
    expect(byRole(page.root, 'button', 'Deactivate Bridge')?.textContent).toBe('Deactivate');
    expect(byRole(page.root, 'button', 'Activate Plank')?.textContent).toBe('Activate');
    expect(hasText(page.root, 'Inactive')).toBe(true);

    await press(byRole(page.root, 'button', 'Deactivate Bridge'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/d1/active`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/d1/active`))).toEqual({ is_active: false });
  });

  it('pins an exercise, and rolls the pin back with the server message when the limit refuses it', async () => {
    let release = () => undefined as void;
    const gate = new Promise<void>((resolve) => { release = resolve; });
    const page = await physio(undefined, {
      [`POST ${PHYSIO}/e1/pin`]: async () => {
        await gate;
        return invalid({}, 'You can pin at most 15 exercises.');
      },
    });

    await press(byRole(page.root, 'button', 'Pin exercise: Wall squat'));
    // The flip shows at once ...
    await waitFor(() => byRole(page.root, 'button', 'Unpin exercise: Wall squat'), 'the optimistic pin');
    expect(byRole(page.root, 'button', 'Unpin exercise: Wall squat')?.getAttribute('aria-pressed')).toBe('true');

    release();
    // ... and goes back when the server says no.
    await waitFor(() => byRole(page.root, 'button', 'Pin exercise: Wall squat'), 'the rolled back pin');
    expect(byRole(page.root, 'button', 'Pin exercise: Wall squat')?.getAttribute('aria-pressed')).toBe('false');
    expect(page.api.calls(`POST ${PHYSIO}/e1/pin`)).toHaveLength(1);
    expect(vi.mocked(toast)).toHaveBeenCalledWith(expect.objectContaining({ body: 'You can pin at most 15 exercises.', status: 'danger' }));
  });

  it('shows the checkboxes only in select mode, and Escape leaves it', async () => {
    const page = await physio();
    expect(byRole(page.root, 'checkbox', 'Select Wall squat')).toBeNull();
    expect(toolbar(page.root)).toBeNull();

    await select(page.root);
    expect(byRole(page.root, 'checkbox', 'Select Wall squat')).not.toBeNull();
    expect(byRole(page.root, 'checkbox', 'Select Bridge')).not.toBeNull();
    expect(toolbar(page.root)).not.toBeNull();
    await press(byRole(page.root, 'checkbox', 'Select Wall squat'));
    expect(hasText(page.root, '1 selected')).toBe(true);

    await key(document.body, 'Escape');
    expect(toolbar(page.root)).toBeNull();
    expect(byRole(page.root, 'checkbox', 'Select Wall squat')).toBeNull();

    await select(page.root);
    expect(hasText(page.root, '0 selected')).toBe(true);
    await press(byRole(toolbar(page.root)!, 'button', 'Cancel'));
    expect(toolbar(page.root)).toBeNull();
  });

  it('activates and deactivates the selected exercises', async () => {
    const change = { default_count: 1, custom_count: 1, total: 2, library_mode_changed: false };
    const page = await physio(undefined, { [`POST ${PHYSIO}/active`]: { data: change }, [`POST ${PHYSIO}/e2/active`]: { data: change } });
    await select(page.root);

    await press(byRole(page.root, 'checkbox', 'Select Wall squat'));
    await press(byRole(page.root, 'checkbox', 'Select Bridge'));
    expect(byRole(toolbar(page.root)!, 'button', 'Activate')).toBeNull();
    await press(byRole(toolbar(page.root)!, 'button', 'Deactivate'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/active`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/active`))).toEqual({ ids: ['e1', 'd1'], is_active: false });
    await waitFor(() => hasText(page.root, '0 selected'));

    await press(byRole(page.root, 'checkbox', 'Select Plank'));
    await press(byRole(page.root, 'checkbox', 'Select Side plank'));
    expect(byRole(toolbar(page.root)!, 'button', 'Deactivate')).toBeNull();
    await press(byRole(toolbar(page.root)!, 'button', 'Activate'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/active`).length === 2);
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/active`))).toEqual({ ids: ['e2', 'e3'], is_active: true });

    await press(byRole(page.root, 'checkbox', 'Select Wall squat'));
    await press(byRole(page.root, 'checkbox', 'Select Plank'));
    expect(byRole(toolbar(page.root)!, 'button', 'Activate')).not.toBeNull();
    expect(byRole(toolbar(page.root)!, 'button', 'Deactivate')).not.toBeNull();
    await press(byRole(toolbar(page.root)!, 'button', 'Activate'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/e2/active`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/e2/active`))).toEqual({ is_active: true });
  });

  it('offers to activate all matches only while inactive exercises can match', async () => {
    const change = { default_count: 1, custom_count: 1, total: 2, library_mode_changed: false };
    const routes = { [`POST ${PHYSIO}/active/preview`]: { data: change }, [`POST ${PHYSIO}/active/filter`]: { data: change } };

    const active = await physio(undefined, routes);
    await select(active.root);
    expect(byRole(toolbar(active.root)!, 'button', 'Deactivate all matching filters')).not.toBeNull();
    expect(byRole(toolbar(active.root)!, 'button', 'Activate all matching filters')).toBeNull();
    active.unmount();

    for (const status of ['inactive', 'all']) {
      const page = await physio(`/physio-dashboard/exercises?active_status=${status}`, routes);
      await select(page.root);
      await press(byRole(toolbar(page.root)!, 'button', 'Activate all matching filters'));
      const dialog = await waitFor(() => (hasText(page.root, 'This activates 2 exercises.') ? byRole(page.root, 'alertdialog') : null), 'the count');
      expect(bodyOf(page.api.last(`POST ${PHYSIO}/active/preview`))).toMatchObject({ library_source: 'all', active_status: status, is_active: true });
      await press(byRole(dialog, 'button', 'Activate'));
      await waitFor(() => page.api.calls(`POST ${PHYSIO}/active/filter`).length === 1);
      expect(bodyOf(page.api.last(`POST ${PHYSIO}/active/filter`))).toMatchObject({ active_status: status, is_active: true });
      await waitFor(() => toolbar(page.root) === null, 'select mode to end');
      page.unmount();
    }
  });

  it('deactivates every match after counting them', async () => {
    const change = { default_count: 1, custom_count: 1, total: 2, library_mode_changed: false };
    const page = await physio(undefined, { [`POST ${PHYSIO}/active/preview`]: { data: change }, [`POST ${PHYSIO}/active/filter`]: { data: change } });
    await select(page.root);

    await press(byRole(page.root, 'button', 'Deactivate all matching filters'));
    const dialog = await waitFor(() => (hasText(page.root, 'This deactivates 2 exercises.') ? byRole(page.root, 'alertdialog') : null), 'the count');
    expect(bodyOf(page.api.last(`POST ${PHYSIO}/active/preview`))).toMatchObject({ library_source: 'all', active_status: 'active', is_active: false });
    await press(byRole(dialog, 'button', 'Deactivate'));
    await waitFor(() => page.api.calls(`POST ${PHYSIO}/active/filter`).length === 1);
  });

  it('creates an exercise from the form', async () => {
    const page = await physio(undefined, { [`POST ${PHYSIO}`]: { data: { id: 'e9', name: 'Step up', warning: null } } });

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
    const page = await physio(undefined, { [`POST ${PHYSIO}`]: invalid({ name: ['The name has already been taken.'] }) });

    await press(byRole(page.root, 'button', 'New exercise'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Create exercise/));
    await typeInto(byLabel(dialog, /^Name/), 'Wall squat');
    await press(byRole(dialog, 'button', 'Create exercise'));

    await waitFor(() => hasText(dialog, 'The name has already been taken.'));
  });

  it('loads an exercise into the edit form and saves it', async () => {
    const detail = { ...mine, desc: '', instructions: '', body_area_label: 'Knee', difficulty_label: 'Easy', target_muscle_label: 'Quadriceps', instruction_steps: [], documents: [], legacy: {}, catalog, edit: { name: 'Wall squat', desc: 'Back flat on the wall', instructions: '', video_url: '', target_munscle: 'quads', body_area: 'knee', difficulety_klevel: 'easy', equipment_needed: '', is_active: true } };
    const page = await physio(undefined, { [`GET ${PHYSIO}/e1`]: { data: detail }, [`PUT ${PHYSIO}/e1`]: { data: { name: 'Wall sit' } } });

    await press(byRole(page.root, 'button', 'Edit Wall squat'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Edit exercise/));
    expect((byLabel(dialog, /^Description/) as HTMLTextAreaElement).value).toBe('Back flat on the wall');
    await typeInto(byLabel(dialog, /^Name/), 'Wall sit');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.calls(`PUT ${PHYSIO}/e1`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${PHYSIO}/e1`))).toMatchObject({ name: 'Wall sit', body_area: 'knee', is_active: true });
  });

  it('shows the table view with its select column', async () => {
    const page = await physio();

    await press(byRole(page.root, 'radio', 'Table'));
    const table = byRole(page.root, 'table');
    expect(table).not.toBeNull();
    expect(byRole(table!, 'button', 'Pin exercise: Wall squat')).not.toBeNull();
    expect(byRole(table!, 'button', 'Deactivate Bridge')).not.toBeNull();
    expect(byRole(table!, 'checkbox', 'Select Wall squat')).toBeNull();

    await select(page.root);
    expect(byRole(table!, 'checkbox', 'Select Wall squat')).not.toBeNull();
  });

  it('explains a library with no exercises, and a search with no matches', async () => {
    const empty = await openPhysio(undefined, { [LIST]: { ...physioList([], 1, false, { total: 0, myCustom: 0, defaultLibrary: 0 }) } });
    await waitFor(() => hasText(empty.root, 'No exercises yet.'));
    expect(byRole(empty.root, 'button', 'New exercise')).not.toBeNull();
    empty.unmount();

    const none = await openPhysio('/physio-dashboard/exercises?source=mine&difficulty=expert', { [LIST]: { ...physioList([]) } });
    await waitFor(() => hasText(none.root, 'No exercises match these filters.'));
    await press(byRole(none.root, 'button', 'Clear filters'));
    await waitFor(() => lastParams(none)?.difficulty === '' && lastParams(none)?.library_source === 'all');
    expect(none.location().search).toBe('');
  });

  it('shows an error with a way to try again', async () => {
    let failing = true;
    const page = await openPhysio(undefined, { [LIST]: () => (failing ? { status: 500, data: { message: 'Down' } } : physioList(rows)) });

    const retry = await waitFor(() => byRole(page.root, 'button', 'Try again'), 'the retry button');
    failing = false;
    await press(retry);

    await waitFor(() => hasText(page.root, 'Wall squat'));
  });
});
