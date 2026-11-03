import { Breadcrumb } from '@/components/common/Breadcrumb';
import type { Breadcrumb as ShellCrumb } from '../../lib/shell/pageMeta';

/**
 * Shell header breadcrumb only (pages must not render a second trail in the body).
 * Phones show the current crumb only; desktop collapses long trails to an ellipsis.
 */
export function HeaderBreadcrumb({ crumbs, relabel = (label) => label }: { crumbs: ShellCrumb[]; relabel?: (label: string) => string }) {
  if (crumbs.length === 0) {
    return null;
  }

  return <Breadcrumb items={crumbs.map((crumb) => ({ label: relabel(crumb.label), url: crumb.url }))} maxVisible={4} currentOnlyBelowMd truncate />;
}
