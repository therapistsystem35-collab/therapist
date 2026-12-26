import type { ReactNode } from 'react';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton, type PageSkeletonVariant } from '@/components/common/PageSkeleton';

/** The part of a TanStack Query result the boundary reads. */
export interface QuerySlice<T> {
  data: T | undefined;
  isError: boolean;
  isFetching: boolean;
  refetch: () => unknown;
}

export interface QueryBoundaryProps<T> {
  query: QuerySlice<T>;
  /** What to show while the first load runs. Defaults to a `PageSkeleton` of `variant`. */
  skeleton?: ReactNode;
  variant?: PageSkeletonVariant;
  /** `compact` inside a card, section or modal. */
  size?: 'default' | 'compact';
  /** When the loaded data counts as empty, show `state` (a `EmptyState`) instead of the children. */
  empty?: { when: (data: T) => boolean; state: ReactNode };
  children: (data: T) => ReactNode;
}

/**
 * The four states of a data region, one at a time: skeleton, data, empty, or a retryable error. It follows the
 * rule the pages already hold: an error shows only when there is no data, so a failed refetch never hides numbers
 * the user already has, and a failed load is never read as "nothing here".
 */
export function QueryBoundary<T>({ query, skeleton, variant = 'list', size = 'default', empty, children }: QueryBoundaryProps<T>) {
  if (query.data !== undefined) {
    return <>{empty !== undefined && empty.when(query.data) ? empty.state : children(query.data)}</>;
  }

  if (query.isError) {
    return <ErrorState size={size} onRetry={() => void query.refetch()} retrying={query.isFetching} />;
  }

  return <>{skeleton ?? <PageSkeleton variant={variant} />}</>;
}
