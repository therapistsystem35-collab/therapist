import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { router } from './router';

/**
 * React SPA entry. Served by the `/next` host view (Phase 1.4–1.5).
 * Global CSS comes from styles/<panel>.css, imported by each shell (Phase 1.3).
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
