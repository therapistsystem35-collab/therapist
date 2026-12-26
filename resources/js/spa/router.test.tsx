// @vitest-environment jsdom
import { matchRoutes, type RouteObject } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { router } from './router';

type Lazy = () => Promise<{ Component?: unknown; element?: unknown }>;

function lazyRoutes(routes: readonly RouteObject[], parent = ''): Array<{ path: string; lazy: Lazy }> {
  return routes.flatMap((route) => {
    const path = route.index ? `${parent} (index)` : [parent, route.path].filter(Boolean).join('/');
    const own = typeof route.lazy === 'function' ? [{ path, lazy: route.lazy as Lazy }] : [];
    return [...own, ...lazyRoutes(route.children ?? [], route.index ? parent : path)];
  });
}

const leaf = (url: string) => matchRoutes(router.routes, url)?.at(-1)?.route;

describe('router', () => {
  it('resolves every lazy route to a page component', async () => {
    const routes = lazyRoutes(router.routes);
    expect(routes.length).toBeGreaterThan(60);

    const broken: string[] = [];
    for (const route of routes) {
      const loaded = await route.lazy();
      if (typeof loaded.Component !== 'function' && loaded.element === undefined) {
        broken.push(route.path);
      }
    }

    expect(broken).toEqual([]);
  }, 60_000);

  it('keeps an unknown panel URL inside its panel, and anything else on the full-page not found', () => {
    for (const panel of ['/admin-dashboard', '/physio-dashboard', '/patient-dashboard']) {
      const route = leaf(`${panel}/no-such-page`);
      expect(route?.path).toBe('*');
      expect(matchRoutes(router.routes, `${panel}/no-such-page`)?.some((match) => match.route.path === panel)).toBe(true);
    }

    const outside = matchRoutes(router.routes, '/no-such-page');
    expect(outside).toHaveLength(2);
    expect(outside?.at(-1)?.route.path).toBe('*');
  });

  it('matches the panel URLs with their params', () => {
    expect(matchRoutes(router.routes, '/patient-dashboard/case/enc-1')?.at(-1)?.params).toMatchObject({ encryptedInjuryId: 'enc-1' });
    expect(matchRoutes(router.routes, '/admin-dashboard/blog-posts/p1/edit')?.at(-1)?.params).toMatchObject({ postId: 'p1' });
    expect(matchRoutes(router.routes, '/book/clinic-a')?.at(-1)?.params).toMatchObject({ slug: 'clinic-a' });
    expect(leaf('/book/clinic-a/time')?.path).toBe('/book/:slug/:step?');
    expect(leaf('/booking/t1/cancel/appointment')?.path).toBe('/booking/:token/cancel/:kind');
    expect(leaf('/booking/t1/change')?.path).toBe('/booking/:token/change');
  });
});
