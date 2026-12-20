import type { ReactNode } from 'react';
import { ReadOnlyContext } from '@/components/common/readOnly';
import { useMe } from '@/lib/auth/useMe';

/** Fills the read only state from /api/me (TherapistSubscriptionGuard::isLockedOut). */
export function ReadOnlyProvider({ children }: { children: ReactNode }) {
  const { data } = useMe();

  return <ReadOnlyContext.Provider value={data?.subscription?.locked_out === true}>{children}</ReadOnlyContext.Provider>;
}
