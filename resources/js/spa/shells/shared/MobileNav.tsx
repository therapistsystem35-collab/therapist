import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { ArrowRightOnRectangleIcon, EllipsisHorizontalIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { Button } from '../../components/ui/Button';
import { filamentPath, isActivePath, pathMatches } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { LogoutForm } from './LogoutForm';
import { NotificationBadge } from './NavBadges';
import { RawSvg } from './RawSvg';
import { ShellLink } from './ShellLink';

type Item = ShellNavItem & { url: string };

/**
 * Bottom bar for small screens.
 * `all` lists every destination (Patient). `more` pins a few and puts the rest in a sheet (Physio, Admin).
 */
export function MobileNav({
  shell,
  mode,
  primaryUrls,
  homeLabel,
}: {
  shell: ShellData;
  mode: 'all' | 'more';
  primaryUrls?: string[];
  homeLabel?: string;
}) {
  const currentPath = filamentPath(useLocation().pathname);
  const [moreOpen, setMoreOpen] = useState(false);
  const items = shell.navigation.flatMap((group) => group.items).filter((item): item is Item => !item.ghost && item.url !== null);

  const isActive = (item: Item) =>
    mode === 'more'
      ? isActivePath(item.active_paths, currentPath) || (item.url !== shell.urls.dashboard && pathMatches(`${item.url}/*`, currentPath))
      : isActivePath(item.active_paths, currentPath);

  const pinned = mode === 'more' ? pin(items, primaryUrls) : items;
  const rest = mode === 'more' ? items.filter((item) => !pinned.some((primary) => primary.url === item.url)) : [];
  const moreActive = rest.some(isActive);

  useEffect(() => {
    setMoreOpen(false);
  }, [currentPath]);

  useEffect(() => {
    const onResize = () => {
      if (window.innerWidth >= 768) {
        setMoreOpen(false);
      }
    };
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);

  return (
    <>
      <nav className="fixed inset-x-0 bottom-0 z-30 flex border-t border-border bg-surface md:hidden" aria-label="Mobile navigation">
        {pinned.map((item) => (
          <ShellLink key={item.url} href={item.url} className={linkClass(isActive(item))} aria-current={isActive(item) ? 'page' : undefined}>
            <span className="relative">
              <RawSvg svg={item.icon_svg} className="size-5" />
              {item.badge === 'notifications' ? (
                <span className="absolute -right-3 -top-2">
                  <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} />
                </span>
              ) : null}
            </span>
            <span className="truncate">{item.url === shell.urls.dashboard && homeLabel ? homeLabel : item.label}</span>
          </ShellLink>
        ))}
        {mode === 'more' && (
          <span className="flex min-w-0 flex-1 items-center justify-center">
            <Button variant={moreActive ? 'primary' : 'ghost'} size="sm" aria-expanded={moreOpen} aria-haspopup="dialog" onClick={() => setMoreOpen(true)}>
              <EllipsisHorizontalIcon className="size-5" />
              <span>More</span>
            </Button>
          </span>
        )}
      </nav>

      {moreOpen && (
        <div className="fixed inset-0 z-40 flex items-end bg-[color-mix(in_srgb,black_45%,transparent)] md:hidden" onClick={() => setMoreOpen(false)}>
          <div role="dialog" aria-label="More" className="max-h-[80vh] w-full overflow-auto rounded-t-card border border-border bg-surface p-4 shadow-overlay" onClick={(event) => event.stopPropagation()}>
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-control font-medium text-foreground">More</h2>
              <Button variant="ghost" size="sm" iconOnly aria-label="Close More menu" onClick={() => setMoreOpen(false)} icon={<XMarkIcon className="size-4" />}>
                Close
              </Button>
            </div>
            <div className="flex flex-col gap-1">
              {rest.map((item) => (
                <ShellLink
                  key={item.url}
                  href={item.url}
                  className={`flex items-center gap-2 rounded-control px-3 py-2 text-control ${isActive(item) ? 'bg-[color-mix(in_srgb,var(--color-primary)_12%,var(--color-surface))] text-primary' : 'text-foreground'}`}
                  aria-current={isActive(item) ? 'page' : undefined}
                  target={item.new_tab ? '_blank' : undefined}
                  rel={item.new_tab ? 'noopener noreferrer' : undefined}
                >
                  <RawSvg svg={item.icon_svg} className="size-5 shrink-0" />
                  <span>{item.label}</span>
                </ShellLink>
              ))}
            </div>
            <div className="mt-3 border-t border-border pt-3">
              <LogoutForm action={shell.urls.logout}>
                <Button variant="secondary" size="sm" type="submit" icon={<ArrowRightOnRectangleIcon className="size-4" />}>
                  Sign out
                </Button>
              </LogoutForm>
            </div>
          </div>
        </div>
      )}
    </>
  );
}

function pin(items: Item[], primaryUrls: string[] | undefined): Item[] {
  const urls = primaryUrls && primaryUrls.length > 0 ? primaryUrls : items.slice(0, 3).map((item) => item.url);
  return urls.map((url) => items.find((item) => item.url === url)).filter((item): item is Item => item !== undefined);
}

function linkClass(active: boolean): string {
  return `flex min-w-0 flex-1 flex-col items-center gap-1 px-1 py-2 text-label ${active ? 'text-primary' : 'text-muted'}`;
}
