// @vitest-environment jsdom
import { expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { AuthLayout } from './AuthLayout';

it('changes the auth background when navigating between account screens', async () => {
  const page = await renderPage(<AuthLayout />, { path: '/login', route: '/*', panel: null });

  for (const path of ['/login?locale=ar', '/forgot-password', '/activate/test-token']) {
    await page.visit(path);
    expect(page.root.querySelector('.tl-auth-gradient[aria-hidden="true"]'), path).not.toBeNull();
    expect(page.root.querySelector('.tl-support-background'), path).toBeNull();
  }

  for (const path of ['/verify-reset-otp', '/reset-password/test-token', '/two-factor-challenge', '/user/confirm-password', '/email/verify']) {
    await page.visit(path);
    expect(page.root.querySelector('.tl-auth-gradient'), path).toBeNull();
    expect(page.root.querySelector('.tl-support-background'), path).not.toBeNull();
  }
});
