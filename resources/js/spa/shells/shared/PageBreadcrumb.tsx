import { Breadcrumb } from '@/components/common/Breadcrumb';
import { useCurrentPageMeta } from '../../lib/shell/pageMeta';

/**
 * The breadcrumb trail of a nested page (details, create / edit forms, sub-views), for shells with no top bar.
 * It reads the trail each page already declares with usePageMeta({ breadcrumbs }), so a page needs no markup of its own.
 * Top-level pages (a trail of one) show nothing: the page title already says where you are.
 * Phones keep the parent link too, since it is the way back.
 */
export function PageBreadcrumb() {
  const crumbs = useCurrentPageMeta().breadcrumbs ?? [];
  if (crumbs.length < 2) {
    return null;
  }

  return (
    <div data-page-breadcrumb="" className="mb-3">
      <Breadcrumb items={crumbs} maxVisible={4} truncate />
    </div>
  );
}
