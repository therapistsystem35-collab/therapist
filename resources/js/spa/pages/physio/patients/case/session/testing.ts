import type { SessionExerciseRow, SessionPanelData, SessionTemplateRow } from '@/lib/api/physio/caseSession';

/** The session panel's test fixtures: one session of one case, and the routes that serve it. */
export const BASE = '/physio/patients/p1/cases/c1/sessions/s1';

export const exercise = (id: string, name: string, over: Partial<SessionExerciseRow> = {}): SessionExerciseRow => ({
  id,
  exercise_id: `lib-${id}`,
  name,
  body_area: 'Knee',
  sets: 3,
  reps: 12,
  weight: 5,
  duration_seconds: 60,
  times_per_day: 2,
  days_per_week: 5,
  side: 'left',
  equipment: 'Band',
  notes: 'Slow tempo',
  is_homework: true,
  has_dose: true,
  ...over,
});

export const template = (id: string, name: string, over: Partial<SessionTemplateRow> = {}): SessionTemplateRow => ({
  id,
  name,
  filled: false,
  assigned_at_label: 'Nov 3, 2026',
  filled_at_label: null,
  ...over,
});

export const session = (over: Partial<SessionPanelData> = {}): { data: SessionPanelData } => ({
  data: {
    id: 's1',
    case_ordinal: 2,
    date: '2026-11-05',
    date_label: 'Nov 5, 2026',
    duration: 45,
    pain_before: 6,
    pain_after: 3,
    progression: 'Improving',
    notes: 'Warm up first',
    feedback: 'Felt better',
    treatment: 'Electrotherapy and mobilisation',
    closed: false,
    exercises: [exercise('x1', 'Squat'), exercise('x2', 'Lunge', { sets: null, reps: null, weight: null, duration_seconds: null, times_per_day: null, days_per_week: null, side: null, notes: null, has_dose: false })],
    exercises_without_dose: 1,
    templates: [template('t1', 'Knee re-assessment'), template('t2', 'Pain scale', { filled: true, filled_at_label: 'Nov 4, 2026' })],
    payment: { total: '$20.00', count: 1 },
    assignable_templates: [{ id: 'a1', name: 'Gait analysis' }, { id: 'a2', name: 'Strength test' }],
    ...over,
  },
});

export const caseDetail = {
  data: {
    patient_id: 'p1',
    case_id: 'c1',
    closed: false,
    assignable_templates: [{ id: 'a1', name: 'Gait analysis' }, { id: 'a2', name: 'Strength test' }],
  },
};

/** An empty library list: the exercise picker's first page. */
export const library = (names: string[] = []) => ({
  data: names.map((name, index) => ({ id: `lib${index + 1}`, name, is_active: true, is_default: true, body_area: 'Knee', target_munscle: 'Quadriceps', difficulety_klevel: '', equipment_needed: '', video_url: '', cover_url: null })),
  meta: { total: names.length, per_page: 24, current_page: 1, has_more: false },
  pinned_count: 0,
  catalog: { body_areas: [{ value: 'Knee', label: 'Knee' }], target_muscles: [{ value: 'Quadriceps', label: 'Quadriceps' }], difficulties: [], legacy: {}, not_specified: 'Not specified' },
});
