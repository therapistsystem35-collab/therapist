// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AdminExerciseCard } from '../../../lib/api/admin/exercises';
import { ExercisesPage } from './ExercisesPage';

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
  body_area_label: 'Knee',
  difficulty_label: 'Easy',
  target_muscle_label: 'Quadriceps',
  ...extra,
});

const adminList = {
  data: [adminCard('a1', 'Clamshell')],
  meta: { total: 1, per_page: 24, current_page: 1, has_more: false },
  stats: { total: 120, active: 110, inactive: 10, default_library: 100, with_images: 90, without_images: 30 },
  filterOptions: { body_areas: [{ value: 'knee', label: 'Knee' }], difficulties: [{ value: 'easy', label: 'Easy' }], target_muscles: [{ value: 'quads', label: 'Quadriceps' }] },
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
    expect(byLabel(page.root, 'Body area')?.querySelector('option[value="knee"]')?.textContent).toBe('Knee');
    expect(page.root.querySelector('[title="All records in the library"]')).not.toBeNull();
    // Area, difficulty and muscle are separate chips, in that order.
    expect(hasText(page.root, 'KneeEasyQuadriceps')).toBe(true);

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
