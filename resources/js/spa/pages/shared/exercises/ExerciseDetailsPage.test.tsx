// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AdminExerciseDetail } from '../../../lib/api/admin/exercises';
import type { PhysioExerciseDetail } from '../../../lib/api/physio/exercises';
import { ExerciseDetailsPage } from './ExerciseDetailsPage';

const catalog = { body_areas: [{ value: 'knee', label: 'Knee' }], target_muscles: [{ value: 'quads', label: 'Quadriceps' }], difficulties: [{ value: 'easy', label: 'Easy' }], legacy: {}, not_specified: 'Not specified' };

function physioDetail(extra: Partial<PhysioExerciseDetail> = {}): PhysioExerciseDetail {
  return {
    id: 'e1',
    name: 'Wall squat',
    is_active: true,
    is_default: false,
    body_area: 'knee',
    target_munscle: 'quads',
    difficulety_klevel: 'easy',
    equipment_needed: 'Wall',
    video_url: 'https://videos.test/squat',
    cover_url: null,
    is_own: true,
    can_toggle_active: true,
    can_edit: true,
    can_pin: true,
    can_delete: true,
    is_pinned: false,
    library_label: null,
    library_label_text: null,
    desc: 'Builds quad strength.',
    instructions: '',
    body_area_label: 'Knee',
    difficulty_label: 'Easy',
    target_muscle_label: 'Quadriceps',
    instruction_steps: ['Lean on the wall.', 'Slide down.'],
    documents: [],
    legacy: {},
    catalog,
    edit: { name: 'Wall squat', desc: 'Builds quad strength.', instructions: '', video_url: '', target_munscle: 'quads', body_area: 'knee', difficulety_klevel: 'easy', equipment_needed: 'Wall', is_active: true },
    ...extra,
  };
}

const physioUsage = (rows: unknown[] = [{ id: 'u1', patient_name: 'Rana Haddad', date: 'Nov 2, 2026', date_iso: '2026-11-02', injury_title: 'Knee pain', injury_body_area: 'Knee', sets: 3, reps: 12, weight: null, weight_label: '—', duration_seconds: null, duration_label: '—', notes: null }]) => ({
  data: {
    rows,
    pagination: { total: rows.length, per_page: 50, current_page: 1, last_page: 1, from: 1, to: rows.length, capped: false, full_total: rows.length },
    stats: { total: rows.length, unique_patients: 1, unique_sessions: 1, date_from: null, date_to: null },
    patient_filter_options: [{ id: 'p1', label: 'Rana Haddad' }],
    injury_filter_options: [{ id: 'i1', label: 'Knee pain' }],
  },
});

const PHYSIO = '/physio/exercises/e1';

const openPhysio = (routes: Record<string, Handler> = {}, search = '?exercise=e1') =>
  renderPage(<ExerciseDetailsPage panel="physio" />, {
    path: `/physio-dashboard/exercises/details${search}`,
    route: '/physio-dashboard/exercises/*',
    routes: { [`GET ${PHYSIO}`]: { data: physioDetail() }, [`GET ${PHYSIO}/usage`]: physioUsage(), ...routes },
  });

async function physio(routes: Record<string, Handler> = {}) {
  const page = await openPhysio(routes);
  await waitFor(() => hasText(page.root, 'Builds quad strength.'), 'the exercise');
  return page;
}

describe('ExerciseDetailsPage (physio)', () => {
  it('shows the classification, the steps and the sessions it is used in', async () => {
    const page = await physio();

    expect(page.meta().title).toBe('Wall squat');
    expect(hasText(page.root, 'QuadricepsEquipmentWall')).toBe(true);
    expect(byRole(page.root, 'link', 'Watch exercise video')?.getAttribute('href')).toBe('https://videos.test/squat');
    expect(allItems(page.root)).toEqual(['Lean on the wall.', 'Slide down.']);
    await waitFor(() => hasText(page.root, 'Rana Haddad'));
    expect(hasText(page.root, 'Knee pain · Knee')).toBe(true);
  });

  it('filters the usage by patient and resets the filters', async () => {
    const page = await physio();
    await waitFor(() => byLabel(page.root, 'Patient')?.querySelector('option[value="p1"]'), 'the patient options');

    await choose(byLabel(page.root, 'Patient'), 'p1');
    await waitFor(() => page.api.last(`GET ${PHYSIO}/usage`)?.params?.patient_id === 'p1');

    // The reset waits while the usage is fetching.
    await press(await waitFor(() => { const reset = byRole(page.root, 'button', /^(Reset filters|Clear)$/); return reset && !reset.hasAttribute('disabled') ? reset : null; }, 'the reset button'));
    expect((byLabel(page.root, 'Patient') as HTMLSelectElement).value).toBe('');
  });

  it('edits the exercise from its saved values', async () => {
    const page = await physio({ [`PUT ${PHYSIO}`]: { data: { name: 'Wall sit' } } });

    await press(byRole(page.root, 'button', 'Edit'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Edit exercise/));
    await typeInto(byLabel(dialog, /^Name/), 'Wall sit');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.calls(`PUT ${PHYSIO}`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${PHYSIO}`))).toMatchObject({ name: 'Wall sit', equipment_needed: 'Wall' });
  });

  it('deletes the exercise after confirming and goes back to the library', async () => {
    const page = await physio({ [`DELETE ${PHYSIO}`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', 'Delete'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Remove Wall squat from your library.')).toBe(true);
    await press(byRole(dialog, 'button', 'Delete exercise'));

    await waitFor(() => page.location().pathname === '/physio-dashboard/exercises', 'the library');
  });

  it('offers no edit or delete on a library exercise the therapist does not own', async () => {
    const page = await physio({ [`GET ${PHYSIO}`]: { data: physioDetail({ is_default: true, can_edit: false, can_delete: false }) } });

    expect(hasText(page.root, 'Default library')).toBe(true);
    expect(byRole(page.root, 'button', 'Edit')).toBeNull();
    expect(byRole(page.root, 'button', 'Delete')).toBeNull();
  });

  it('says when the exercise is not there, and retries other failures', async () => {
    const missing = await openPhysio({ [`GET ${PHYSIO}`]: reply(404, {}) });
    await waitFor(() => hasText(missing.root, 'Exercise not found.'));
    missing.unmount();

    const none = await openPhysio({}, '');
    expect(hasText(none.root, 'Exercise not found.')).toBe(true);
    none.unmount();

    const failed = await openPhysio({ [`GET ${PHYSIO}`]: reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
  });
});

function allItems(root: HTMLElement): string[] {
  return Array.from(root.querySelectorAll('ol > li'), (item) => item.textContent ?? '');
}

describe('ExerciseDetailsPage (admin)', () => {
  const adminDetail: AdminExerciseDetail = {
    id: 'a1',
    name: 'Clamshell',
    is_active: true,
    is_default: true,
    body_area: 'hip',
    target_munscle: 'glutes',
    difficulety_klevel: 'easy',
    equipment_needed: '',
    video_url: '',
    cover_url: null,
    body_area_label: 'Hip',
    difficulty_label: 'Easy',
    target_muscle_label: 'Glutes',
    exercise_number: 42,
    created_at_label: 'Nov 3, 2026 · 09:05',
    updated_at_label: null,
    images_count: 0,
    documents_count: 3,
    can_delete: false,
    creater_owner_label: null,
    desc: '',
    instructions: '',
    instruction_steps: [],
    created_at: null,
    updated_at: null,
    owner_label: null,
    documents: [],
    edit: { name: 'Clamshell', desc: '', instructions: '', video_url: '', target_munscle: 'Glutes', body_area: 'Hip', difficulety_klevel: 'Easy', equipment_needed: '', creater_type: 'me', creater_therapist_id: '', creater_other_label: '', is_active: true, is_default: true },
    options: { body_areas: [], target_muscles: [], difficulties: [], therapists: [], not_specified: 'Not specified' },
  };
  const usageOf = (patients: number, capped = false, lastPage = 1) => ({ data: { rows: [{ patient_user_id: 7, therapist_name: 'Dr. Maya Saab', date: 'Nov 1, 2026' }], pagination: { total: 1, per_page: 50, current_page: 1, last_page: lastPage, from: 1, to: 1, capped, full_total: 1 }, stats: { total: 1, unique_sessions: 1, unique_patients: patients }, therapist_filter_options: [{ id: 't1', label: 'Dr. Maya Saab' }] } });
  const usage = usageOf(4);

  it('shows the library status, the usage by therapist, and no delete for a used exercise', async () => {
    const page = await renderPage(<ExerciseDetailsPage panel="admin" />, {
      path: '/admin-dashboard/exercise-details?exercise=a1',
      panel: 'admin',
      routes: { 'GET /admin/exercises/a1': { data: adminDetail }, 'GET /admin/exercises/a1/usage': usage },
    });
    await waitFor(() => hasText(page.root, 'Library status'));

    expect(hasText(page.root, 'Body areaHip')).toBe(true);
    expect(hasText(page.root, 'Attachments3Exercise ID#42')).toBe(true);
    expect(hasText(page.root, 'CreatedNov 3, 2026 · 09:05Last updated—')).toBe(true);
    expect(byRole(page.root, 'heading', 'Description')).not.toBeNull();
    await waitFor(() => hasText(page.root, '1 matching record in 1 unique session, across 4 patient accounts.'));
    expect(hasText(page.root, '#7')).toBe(true);
    const remove = byRole(page.root, 'button', 'Delete');
    expect(remove?.hasAttribute('disabled')).toBe(true);
    expect(remove?.getAttribute('title')).toBe('Cannot delete: this exercise is used in one or more workout sessions');

    await choose(byLabel(page.root, 'Therapist'), 't1');
    await waitFor(() => page.api.last('GET /admin/exercises/a1/usage')?.params?.therapist_id === 't1');
    await waitFor(() => hasText(page.root, 'Filters active — page 1 of 1'));
  });

  it('says a single patient account in the singular and flags a capped history', async () => {
    const page = await renderPage(<ExerciseDetailsPage panel="admin" />, {
      path: '/admin-dashboard/exercise-details?exercise=a1',
      panel: 'admin',
      routes: { 'GET /admin/exercises/a1': { data: adminDetail }, 'GET /admin/exercises/a1/usage': usageOf(1, true, 2) },
    });

    await waitFor(() => hasText(page.root, 'across 1 patient account.'));
    expect(hasText(page.root, 'Capped at 5,000 rows (100 pages)')).toBe(true);
    expect(hasText(page.root, '(max 5,000 displayed)')).toBe(true);
  });

  it('pages the usage with the admin footer pager, like every admin table', async () => {
    const page = await renderPage(<ExerciseDetailsPage panel="admin" />, {
      path: '/admin-dashboard/exercise-details?exercise=a1',
      panel: 'admin',
      routes: { 'GET /admin/exercises/a1': { data: adminDetail }, 'GET /admin/exercises/a1/usage': usageOf(1, false, 2) },
    });

    const next = await waitFor(() => byRole(page.root, 'button', 'Next'));
    expect(byRole(page.root, 'button', 'Previous')?.hasAttribute('disabled')).toBe(true);
    expect(page.root.querySelector('nav [aria-current="page"]')).toBeNull();
    await press(next);
    await waitFor(() => String(page.api.last('GET /admin/exercises/a1/usage')?.params?.page) === '2');
  });

  it('confirms a delete with the Filament copy and the session-link hint', async () => {
    const page = await renderPage(<ExerciseDetailsPage panel="admin" />, {
      path: '/admin-dashboard/exercise-details?exercise=a1',
      panel: 'admin',
      routes: { 'GET /admin/exercises/a1': { data: { ...adminDetail, can_delete: true } }, 'GET /admin/exercises/a1/usage': usage },
    });
    await waitFor(() => hasText(page.root, 'Library status'));

    await press(byRole(page.root, 'button', 'Delete'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'This action cannot be undone.')).toBe(true);
    expect(hasText(dialog, 'This will permanently remove Clamshell.')).toBe(true);
    expect(hasText(dialog, 'Deletion is only allowed when the exercise is not linked to any workout session.')).toBe(true);
  });
});
