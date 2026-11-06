import { describe, expect, it } from 'vitest';
import { queryKeys } from '../queryKeys';

const root = queryKeys.admin.therapistsRoot;
const startsWithRoot = (key: readonly unknown[]) => expect(key.slice(0, root.length)).toEqual([...root]);
const filters = { search: '', status: 'all', planId: '', ending: 'all', page: 1 };

describe('therapist query keys', () => {
  it('put the directory, the options and every tab under the one key every write invalidates', () => {
    startsWithRoot(queryKeys.admin.therapists(filters));
    startsWithRoot(queryKeys.admin.therapistOptions);
    startsWithRoot(queryKeys.admin.therapist('t-id'));
    startsWithRoot(queryKeys.admin.therapistSubscriptions('t-id', 1, '', 'all'));
    startsWithRoot(queryKeys.admin.therapistQuota('t-id', 1));
    startsWithRoot(queryKeys.admin.therapistActivity('t-id', 'monthly', '', ''));
  });

  it('keep the directory, the options and the therapist page apart', () => {
    const keys = [
      queryKeys.admin.therapists(filters),
      queryKeys.admin.therapistOptions,
      queryKeys.admin.therapist('t-id'),
    ].map((key) => key[root.length]);

    expect(new Set(keys).size).toBe(3);
  });

  it('nest every tab under its therapist, so refreshing one therapist refreshes its tabs', () => {
    const therapist = queryKeys.admin.therapist('t-id');

    for (const tab of [
      queryKeys.admin.therapistSubscriptions('t-id', 2, 'x', 'active'),
      queryKeys.admin.therapistQuota('t-id', 3),
      queryKeys.admin.therapistActivity('t-id', 'custom', '2026-01-01', '2026-01-31'),
    ]) {
      expect(tab.slice(0, therapist.length)).toEqual([...therapist]);
    }
  });
});
