import { createRoot, hydrateRoot } from 'react-dom/client';
import { I18nProvider } from '@/lib/i18n/I18nProvider';
import { loadGroups } from '@/lib/i18n/messages';
import { pageFileOf, pageGroups, type PageFile } from '@renderer/registry/pages';
import type { Direction, Locale, Registry } from '@renderer/registry/types';
import { RenderContext } from '@renderer/render/context';

/**
 * Browser side of a site page (App\Core\Render\SitePage, 8-react-only-frontend-plan.md S4.1).
 *
 * Builds the same tree the renderer did (render/templates.ts), so `hydrateRoot` adopts the
 * server markup. When the renderer was down (`ssr: false`) the body is empty and the page
 * renders here instead. Only the page's registry file is downloaded, and only its
 * translation groups: they must be loaded before hydrating or the text would not match.
 */
type SiteBoot = {
  page: string;
  props: Record<string, unknown>;
  locale: Locale;
  dir: Direction;
  ssr: boolean;
};

const registries: Record<PageFile, () => Promise<{ registry: Registry }>> = {
  marketing: () => import('@renderer/registry/marketing'),
  blog: () => import('@renderer/registry/blog'),
  errors: () => import('@renderer/registry/errors'),
};

function readBoot(): SiteBoot | null {
  const data = JSON.parse(document.getElementById('app-bootstrap')?.textContent || '{}') as { document?: { site?: SiteBoot } };

  return data.document?.site ?? null;
}

async function boot(): Promise<void> {
  const root = document.getElementById('root');
  const site = readBoot();

  if (root === null || site === null) {
    return;
  }

  const file = pageFileOf(site.page);
  const entry = file === null ? undefined : (await registries[file]()).registry[site.page];

  if (entry === undefined) {
    throw new Error(`No site page template named "${site.page}".`);
  }

  const props = entry.schema.parse(site.props);
  const catalog = await loadGroups(site.locale, pageGroups(site.page, entry));
  const Page = entry.component;

  const tree = (
    <RenderContext.Provider value={{ locale: site.locale, dir: site.dir }}>
      <I18nProvider locale={site.locale} dir={site.dir} catalog={catalog}>
        <Page {...props} />
      </I18nProvider>
    </RenderContext.Provider>
  );

  if (site.ssr) {
    hydrateRoot(root, tree);
  } else {
    createRoot(root).render(tree);
  }
}

void boot().catch((error: unknown) => {
  console.error(error);
});
