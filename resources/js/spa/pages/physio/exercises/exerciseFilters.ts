import { useCallback } from 'react';
import { useSearchParams } from 'react-router-dom';

/** The exercise list filters as the page URL carries them. Defaults are left out of the URL. */
export type ExerciseFilters = {
  source: 'all' | 'mine' | 'default';
  q: string;
  body_area: string;
  target_muscle: string;
  difficulty: string;
  active_status: 'active' | 'all' | 'inactive';
  sort: 'name' | 'recent';
};

export const DEFAULT_FILTERS: ExerciseFilters = { source: 'all', q: '', body_area: '', target_muscle: '', difficulty: '', active_status: 'active', sort: 'name' };

const SOURCES: ExerciseFilters['source'][] = ['all', 'mine', 'default'];
const STATUSES: ExerciseFilters['active_status'][] = ['active', 'all', 'inactive'];
const SORTS: ExerciseFilters['sort'][] = ['name', 'recent'];

const oneOf = <T extends string>(allowed: T[], value: string | null, fallback: T): T => allowed.find((option) => option === value) ?? fallback;

/** The five selects (not the search box): how many differ from their default. */
export const countSelectFilters = (filters: ExerciseFilters): number =>
  [filters.body_area !== '', filters.target_muscle !== '', filters.difficulty !== '', filters.active_status !== DEFAULT_FILTERS.active_status, filters.sort !== DEFAULT_FILTERS.sort].filter(Boolean).length;

/** Filters kept in the URL (`?source=mine&difficulty=easy`); changes replace the history entry, so Back leaves the page. */
export function useExerciseFilters() {
  const [params, setParams] = useSearchParams();

  const filters: ExerciseFilters = {
    source: oneOf(SOURCES, params.get('source'), 'all'),
    q: params.get('q') ?? '',
    body_area: params.get('body_area') ?? '',
    target_muscle: params.get('target_muscle') ?? '',
    difficulty: params.get('difficulty') ?? '',
    active_status: oneOf(STATUSES, params.get('active_status'), 'active'),
    sort: oneOf(SORTS, params.get('sort'), 'name'),
  };

  const change = useCallback((patch: Partial<ExerciseFilters>) => {
    setParams((current) => {
      const next = new URLSearchParams(current);
      for (const [key, value] of Object.entries(patch)) {
        if (value === DEFAULT_FILTERS[key as keyof ExerciseFilters]) {
          next.delete(key);
        } else {
          next.set(key, value);
        }
      }
      return next;
    }, { replace: true });
  }, [setParams]);

  return [filters, change] as const;
}
