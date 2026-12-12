import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router-dom';
import { QueryClientProvider } from '@tanstack/react-query';
import { createQueryClient } from './lib/api/queryClient';
import { I18nProvider } from './lib/i18n/I18nProvider';
import { documentGroups, loadGroups } from './lib/i18n/messages';
import { normalizeLocale } from './lib/i18n/translator';
import { reloadIfDocumentHostChanged } from './lib/navigation/documentHost';
import { reloadForNewDeploy } from './lib/navigation/staleChunk';
import { spaConfig } from './lib/spaConfig';
import { router } from './router';
import { preloadPanelShell } from './shells/PanelShell';
// The full-page loader's stylesheet stays on the entry, so every document keeps linking it in <head> as before the shells went lazy.
import './components/common/loading/CssGate';

// Vite's preload of a lazy chunk's CSS/deps failed (stale deploy). Swallow it only when reloading.
window.addEventListener('vite:preloadError', (event) => {
  if (reloadForNewDeploy()) {
    event.preventDefault();
  }
});

// Check the pending location too, so a cross-host link reloads before its lazy page chunk downloads.
router.subscribe((state) => {
  const { pathname, search, hash } = state.navigation.location ?? state.location;
  reloadIfDocumentHostChanged(pathname, search, hash);
});

/**
 * React SPA entry. Served by the panel, auth, and public host views.
 * Each document loads only its own stylesheets from the host view.
 */
const queryClient = createQueryClient();

const root = document.getElementById('root');

if (root) {
  const config = spaConfig();
  const locale = normalizeLocale(config.locale ?? document.documentElement.lang);

  // Physio and the public booking pages (portal 'booking', manage page included) read Western digits in Arabic.
  const westernDigits = config.panel === 'physio' || document.documentElement.dataset.portal === 'booking';

  // Pages read their copy through t() on first render, so their groups load first. The panel's shell chunk loads beside them.
  void Promise.all([
    loadGroups(locale, documentGroups(config.panel, window.location.pathname)).catch(() => ({})),
    preloadPanelShell(config.panel).catch(() => undefined),
  ])
    .then(([catalog]) => {
      createRoot(root).render(
        <StrictMode>
          <I18nProvider locale={locale} dir={config.dir} catalog={catalog} numerals={westernDigits ? 'latn' : undefined}>
            <QueryClientProvider client={queryClient}>
              <RouterProvider router={router} />
            </QueryClientProvider>
          </I18nProvider>
        </StrictMode>,
      );
    });
}
