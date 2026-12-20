import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { EllipsisIcon, Icon, LockIcon, LogOutIcon } from '@/components/common/icons';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Drawer } from '@/components/common/Drawer';
import { adminSectionPath, adminNavLabel } from '@/lib/admin/nav';
import { shellPath, isActivePath, pathMatches } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { LogoutForm } from './LogoutForm';
import { NotificationBadge } from './NavBadges';
import { NavIcon } from './NavIcon';
import { interceptPlanLockClick, usePlanLock } from './PlanLockDialog';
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
  const path = shellPath(useLocation().pathname);
  const currentPath = shell.panel === 'admin' ? adminSectionPath(path) : path;
  const physio = shell.panel === 'physio';
  const labelOf = (item: Item) => (shell.panel === 'admin' ? adminNavLabel(item, t) : item.label);
  const planLock = usePlanLock();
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
      <nav className={physio ? PHYSIO_BAR : 'fixed inset-x-0 bottom-0 z-30 flex border-t border-border bg-background md:hidden'} aria-label={t('portal.shells_shared_mobile_nav.mobile_navigation')}>
        {pinned.map((item) => (
          <ShellLink key={item.url} href={item.url} className={linkClass(isActive(item), physio)} aria-current={isActive(item) ? 'page' : undefined}>
            <span className="relative">
              <NavIcon name={item.icon} />
              {item.badge === 'notifications' ? (
                <span className="absolute -end-3 -top-2">
                  <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} />
                </span>
              ) : null}
            </span>
            <span className="truncate">{item.url === shell.urls.dashboard && homeLabel ? homeLabel : labelOf(item)}</span>
          </ShellLink>
        ))}
        {mode === 'more' && (
          <span className={physio ? PHYSIO_MORE : ADMIN_MORE} data-mobile-more={physio ? undefined : ''} data-active={moreActive || moreOpen ? '' : undefined}>
            <Button variant="ghost" size="sm" aria-expanded={moreOpen} aria-haspopup="dialog" onClick={() => setMoreOpen(true)}>
              <Icon icon={EllipsisIcon} size="md" />
              <span>{t('portal.shells_shared_mobile_nav.more')}</span>
            </Button>
          </span>
        )}
      </nav>

      {mode === 'more' && physio && (
        <Drawer side="bottom" appearance="physio" open={moreOpen} title={t('portal.shells_shared_mobile_nav.more')} onClose={() => setMoreOpen(false)}>
          <div className="grid gap-(--shell-bottom-nav-gap)">
            {rest.map((item) => (
              <ShellLink
                key={item.url}
                href={item.url}
                className={moreLinkClass(isActive(item))}
                aria-current={isActive(item) ? 'page' : undefined}
                aria-haspopup={item.plan_lock ? 'dialog' : undefined}
                target={item.new_tab ? '_blank' : undefined}
                rel={item.new_tab ? 'noopener noreferrer' : undefined}
                onClick={interceptPlanLockClick(item.plan_lock, planLock.open)}
              >
                {item.plan_lock ? <Icon icon={LockIcon} size="md" /> : <NavIcon name={item.icon} />}
                <span>{labelOf(item)}</span>
                {item.plan_lock ? <Badge tone="outline">{item.plan_lock.chip}</Badge> : null}
              </ShellLink>
            ))}
          </div>
          <div className="mt-(--shell-more-link-pad) border-t border-border pt-(--shell-more-link-pad)">
            <LogoutForm action={shell.urls.logout}>
              <div className={PHYSIO_SIGN_OUT}>
                <Button variant="ghost" type="submit" icon={<Icon icon={LogOutIcon} size="md" />}>{t('portal.shells_shared_mobile_nav.sign_out')}</Button>
              </div>
            </LogoutForm>
          </div>
        </Drawer>
      )}

      {mode === 'more' && !physio && (
        <Drawer side="bottom" open={moreOpen} title={t('portal.shells_shared_mobile_nav.more')} onClose={() => setMoreOpen(false)}>
          <div className="flex flex-col gap-1">
            {rest.map((item) => (
              <ShellLink
                key={item.url}
                href={item.url}
                className={`flex items-center gap-2 rounded-md px-3 py-2 text-sm ${isActive(item) ? 'bg-sidebar-primary text-sidebar-primary-foreground' : 'text-foreground'}`}
                aria-current={isActive(item) ? 'page' : undefined}
                target={item.new_tab ? '_blank' : undefined}
                rel={item.new_tab ? 'noopener noreferrer' : undefined}
              >
                <NavIcon name={item.icon} />
                <span>{labelOf(item)}</span>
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

/** Production Physio phone bar and More sheet (mobile-nav.blade.php); every size is a --shell-* variable. */
const PHYSIO_BAR =
  'fixed inset-x-0 bottom-0 z-30 box-border flex min-h-[calc(var(--shell-bottom-nav-h)+env(safe-area-inset-bottom))] border-t border-border bg-background px-(--shell-bottom-nav-pad-x) pt-(--shell-bottom-nav-pad-y) pb-[calc(var(--shell-bottom-nav-pad-y)+env(safe-area-inset-bottom))] md:hidden';

/*
 * The kit Button takes no className, so the Physio "More" tab and the sheet's Sign out are styled from their wrapper.
 * Same sizes as linkClass / moreLinkClass.
 */
const PHYSIO_MORE =
  'flex min-w-0 flex-1 [&>button]:h-auto [&>button]:min-h-(--shell-bottom-nav-item-min-h) [&>button]:w-full [&>button]:flex-col [&>button]:justify-center [&>button]:gap-(--shell-bottom-nav-gap) [&>button]:rounded-(--shell-bottom-nav-radius) [&>button]:px-(--shell-bottom-nav-item-pad-x) [&>button]:py-(--shell-bottom-nav-item-pad-y) [&>button]:text-(length:--shell-bottom-nav-font) [&>button]:leading-(--shell-bottom-nav-line-height) [&>button_svg]:size-(--shell-bottom-nav-icon) data-active:[&>button]:bg-tile data-active:[&>button]:font-bold data-active:[&>button]:text-primary';
/*
 * Admin "More": a plain nav item like the links beside it (muted 12px label, stacked icon), never a filled button. It turns
 * primary while its sheet is open or the current page lives inside it (data-active). Below 1024px the kit's 44px control
 * height wins over the 56px here, as it always has (the bar only shows below 768px).
 */
const ADMIN_MORE =
  'flex min-w-0 flex-1 items-center justify-center [&>button]:h-auto [&>button]:min-h-14 upto-1023:[&>button]:min-h-11 [&>button]:w-full [&>button]:flex-col [&>button]:gap-1 [&>button]:rounded-none [&>button]:bg-transparent [&>button]:px-1 [&>button]:py-2 [&>button]:text-label [&>button]:font-normal [&>button]:text-muted-foreground [&>button]:hover:bg-transparent [&>button]:hover:text-muted-foreground data-active:[&>button]:text-primary data-active:[&>button]:hover:text-primary';
const PHYSIO_SIGN_OUT =
  'flex [&>button]:h-auto [&>button]:min-h-(--shell-more-link-min-h) [&>button]:w-full [&>button]:justify-start [&>button]:gap-(--shell-more-link-pad) [&>button]:rounded-(--shell-bottom-nav-radius) [&>button]:p-(--shell-more-link-pad) [&>button]:text-(length:--shell-more-link-font) [&>button]:font-normal [&>button]:text-foreground [&>button_svg]:size-(--shell-bottom-nav-icon)';

function linkClass(active: boolean, physio = false): string {
  if (physio) {
    return `flex min-h-(--shell-bottom-nav-item-min-h) min-w-0 flex-1 flex-col items-center justify-center gap-(--shell-bottom-nav-gap) rounded-(--shell-bottom-nav-radius) px-(--shell-bottom-nav-item-pad-x) py-(--shell-bottom-nav-item-pad-y) text-(length:--shell-bottom-nav-font) leading-(--shell-bottom-nav-line-height) [&_svg]:size-(--shell-bottom-nav-icon) ${active ? 'bg-tile font-bold text-primary' : 'text-muted-foreground'}`;
  }
  return `flex min-w-0 flex-1 flex-col items-center gap-1 px-1 py-2 text-label ${active ? 'text-primary' : 'text-muted-foreground'}`;
}

function moreLinkClass(active: boolean): string {
  return `flex min-h-(--shell-more-link-min-h) w-full items-center gap-(--shell-more-link-pad) rounded-(--shell-bottom-nav-radius) p-(--shell-more-link-pad) text-start text-(length:--shell-more-link-font) [&_svg]:size-(--shell-bottom-nav-icon) ${active ? 'bg-tile font-bold text-primary' : 'text-foreground'}`;
}
