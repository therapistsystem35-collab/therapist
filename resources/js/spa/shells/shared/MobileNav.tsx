import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { EllipsisIcon, Icon, LogOutIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { Drawer } from '@/components/common/Drawer';
import { shellPath, isActivePath, pathMatches } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { LogoutForm } from './LogoutForm';
import { NotificationBadge } from './NavBadges';
import { NavIcon } from './NavIcon';
import { ShellLink } from './ShellLink';
import { t } from '@/lib/i18n/t';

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
  const currentPath = shellPath(useLocation().pathname);
  const [moreOpen, setMoreOpen] = useState(false);
  const [openedAt, setOpenedAt] = useState(currentPath);
  const items = shell.navigation.flatMap((group) => group.items).filter((item): item is Item => !item.ghost && item.url !== null);

  const isActive = (item: Item) =>
    mode === 'more'
      ? isActivePath(item.active_paths, currentPath) || (item.url !== shell.urls.dashboard && pathMatches(`${item.url}/*`, currentPath))
      : isActivePath(item.active_paths, currentPath);

  const pinned = mode === 'more' ? pin(items, primaryUrls) : items;
  const rest = mode === 'more' ? items.filter((item) => !pinned.some((primary) => primary.url === item.url)) : [];
  const moreActive = rest.some(isActive);

  if (currentPath !== openedAt) {
    setOpenedAt(currentPath);
    setMoreOpen(false);
  }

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
      <nav className="fixed inset-x-0 bottom-0 z-30 flex border-t border-border bg-background md:hidden" aria-label={t('portal.shells_shared_mobile_nav.mobile_navigation')}>
        {pinned.map((item) => (
          <ShellLink key={item.url} href={item.url} className={linkClass(isActive(item))} aria-current={isActive(item) ? 'page' : undefined}>
            <span className="relative">
              <NavIcon name={item.icon} />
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
              <Icon icon={EllipsisIcon} size="md" />
              <span>{t('portal.shells_shared_mobile_nav.more')}</span>
            </Button>
          </span>
        )}
      </nav>

      {mode === 'more' && (
        <Drawer side="bottom" open={moreOpen} title={t('portal.shells_shared_mobile_nav.more')} onClose={() => setMoreOpen(false)}>
          <div className="flex flex-col gap-1">
            {rest.map((item) => (
              <ShellLink
                key={item.url}
                href={item.url}
                className={`flex items-center gap-2 rounded-md px-3 py-2 text-control ${isActive(item) ? 'bg-sidebar-primary text-sidebar-primary-foreground' : 'text-foreground'}`}
                aria-current={isActive(item) ? 'page' : undefined}
                target={item.new_tab ? '_blank' : undefined}
                rel={item.new_tab ? 'noopener noreferrer' : undefined}
              >
                <NavIcon name={item.icon} />
                <span>{item.label}</span>
              </ShellLink>
            ))}
          </div>
          <div className="mt-3 border-t border-border pt-3">
            <LogoutForm action={shell.urls.logout}>
              <Button variant="secondary" size="sm" type="submit" icon={<Icon icon={LogOutIcon} />}>{t('portal.shells_shared_mobile_nav.sign_out')}</Button>
            </LogoutForm>
          </div>
        </Drawer>
      )}
    </>
  );
}

function pin(items: Item[], primaryUrls: string[] | undefined): Item[] {
  const urls = primaryUrls && primaryUrls.length > 0 ? primaryUrls : items.slice(0, 3).map((item) => item.url);
  return urls.map((url) => items.find((item) => item.url === url)).filter((item): item is Item => item !== undefined);
}

function linkClass(active: boolean): string {
  return `flex min-w-0 flex-1 flex-col items-center gap-1 px-1 py-2 text-label ${active ? 'text-primary' : 'text-muted-foreground'}`;
}
