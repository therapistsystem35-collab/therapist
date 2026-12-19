import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';

/**
 * Per-page title + breadcrumbs for the shell header and <title>. Pages call usePageMeta({ title, breadcrumbs }).
 *
 * breadcrumbs: ordered root → current page (url => label); `url: null` renders as the current page.
 * With no breadcrumbs the header shows one crumb = the title (fallback: the panel label).
 * `header: 'panel'` keeps the panel label in the top bar while `title` still names the document: for a page that
 * draws its own trail in the body (the physio patient profile, as the Filament page did).
 */
export type Breadcrumb = { url: string | null; label: string };
export type PageMeta = { title?: string; breadcrumbs?: Breadcrumb[]; header?: 'panel' };

type SetPageMeta = (meta: PageMeta) => void;

// Two contexts: pages only write (the setter never changes), so setting a title re-renders the readers (the shell
// header and breadcrumb), not the page that set it.
const PageMetaContext = createContext<PageMeta | null>(null);
const SetPageMetaContext = createContext<SetPageMeta | null>(null);

export function PageMetaProvider({ children }: { children: ReactNode }) {
  const [meta, setMeta] = useState<PageMeta>({});
  return (
    <SetPageMetaContext.Provider value={setMeta}>
      <PageMetaContext.Provider value={meta}>{children}</PageMetaContext.Provider>
    </SetPageMetaContext.Provider>
  );
}

export function useCurrentPageMeta(): PageMeta {
  return useContext(PageMetaContext) ?? {};
}

export function usePageMeta(meta: PageMeta): void {
  const setMeta = useContext(SetPageMetaContext);
  const key = JSON.stringify(meta);

  useEffect(() => {
    setMeta?.(JSON.parse(key) as PageMeta);
    return () => setMeta?.({});
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key]);
}

/** Header crumbs exactly as shell-open builds them. */
export function headerCrumbs(meta: PageMeta, panelLabel: string): Breadcrumb[] {
  if (meta.header === 'panel') {
    return [{ url: null, label: panelLabel }];
  }
  if (meta.breadcrumbs && meta.breadcrumbs.length > 0) {
    return meta.breadcrumbs;
  }
  return [{ url: null, label: meta.title && meta.title.trim() !== '' ? meta.title.trim() : panelLabel }];
}

/** `{title} - {brand}` like the old panel layout (brand only when there is no title). */
export function documentTitle(title: string | undefined, brand: string): string {
  return title && title.trim() !== '' ? `${title.trim()} - ${brand}` : brand;
}
