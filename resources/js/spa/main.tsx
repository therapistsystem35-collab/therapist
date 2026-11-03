import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { reloadIfDocumentHostChanged } from './lib/navigation/documentHost';
import { router } from './router';

// Check the pending location too, so a cross-host link reloads before its lazy page chunk downloads.
router.subscribe((state) => {
  const { pathname, search, hash } = state.navigation.location ?? state.location;
  reloadIfDocumentHostChanged(pathname, search, hash);
});

/**
 * React SPA entry. Served by the panel, auth, and public host views.
 * Each document loads only its own stylesheets from the host view.
 */
const queryClient = new QueryClient();

const root = document.getElementById('root');

if (root) {
  createRoot(root).render(
    <StrictMode>
      <QueryClientProvider client={queryClient}>
        <RouterProvider router={router} />
      </QueryClientProvider>
    </StrictMode>,
  );
}
