import { ArrowTopRightOnSquareIcon } from '@heroicons/react/24/outline';
import { useLocation } from 'react-router-dom';
import { EmptyState } from '../../components/ui/EmptyState';

/**
 * Rendered inside a panel shell for any /next URL whose page is not in React yet (plan Phase 1.5).
 * Keeps the shell visible (needed for the Phase 1.6 "empty shell vs old shell" side-by-side check)
 * and links to the same page in Filament. Only reachable in the preview: after cutover every route exists.
 */
export function NotMigrated() {
  const { pathname, search, hash } = useLocation();
  const filamentUrl = `${pathname}${search}${hash}`;

  return (
    <EmptyState
      title="This page is not in React yet"
      description={`${pathname} is still served by Filament.`}
      icon={ArrowTopRightOnSquareIcon}
      actions={
        <a className="tm-btn tm-btn--primary" href={filamentUrl}>
          Open the current page
        </a>
      }
    />
  );
}
