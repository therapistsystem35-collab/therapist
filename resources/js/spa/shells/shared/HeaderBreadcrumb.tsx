import { Breadcrumb } from '@/components/common/Breadcrumb';
import type { Breadcrumb as ShellCrumb } from '../../lib/shell/pageMeta';

/**
 * Shell header breadcrumb only (pages must not render a second trail in the body).
 * Phones show the current crumb only; desktop collapses long trails to an ellipsis.
 */
export function HeaderBreadcrumb({
  crumbs,
  relabel = (label) => label,
  physio = false,
}: {
  crumbs: ShellCrumb[];
  relabel?: (label: string) => string;
  /** Physio trail: accent links, a semibold current crumb (the production top bar). */
  physio?: boolean;
}) {
  if (crumbs.length === 0) {
    return null;
  }

  const trail = <Breadcrumb items={crumbs.map((crumb) => ({ label: relabel(crumb.label), url: crumb.url }))} maxVisible={4} currentOnlyBelowMd truncate />;

  return physio ? <div className="min-w-0 **:data-[slot=breadcrumb-link]:text-primary-ink **:data-[slot=breadcrumb-link]:hover:text-primary **:data-[slot=breadcrumb-page]:font-semibold rtl:**:data-[slot=breadcrumb-separator]:-scale-x-100">{trail}</div> : trail;
}
