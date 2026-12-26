import { describe, expect, it } from 'vitest';
import { queryKeys } from '../queryKeys';

const root = queryKeys.admin.subscriptionPlansRoot;
const startsWithRoot = (key: readonly unknown[]) => expect(key.slice(0, root.length)).toEqual([...root]);

describe('subscription plan query keys', () => {
  it('put the list, the preview and plan details under the one key every write invalidates', () => {
    startsWithRoot(queryKeys.admin.subscriptionPlans('active', '12'));
    startsWithRoot(queryKeys.admin.subscriptionPlanPreview);
    startsWithRoot(queryKeys.admin.planDetails('plan-id', 'all', 'all', 2));
  });

  it('keep the list, the preview and plan details apart', () => {
    const keys = [
      queryKeys.admin.subscriptionPlans('all', 'all'),
      queryKeys.admin.subscriptionPlanPreview,
      queryKeys.admin.planDetails('plan-id', 'all', 'all', 1),
    ].map((key) => key[root.length]);

    expect(new Set(keys).size).toBe(3);
  });
});
