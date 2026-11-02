import { useLocation } from 'react-router-dom';
import { Badge } from '../../components/ui/Badge';
import { Collapsible, useCollapsibleOpen } from '../../components/ui/Collapsible';
import { Tooltip } from '../../components/ui/Tooltip';
import { filamentPath, isActivePath } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { ContactSubmissionBadge, NotificationBadge } from './NavBadges';
import { NavIcon } from './NavIcon';
import { ShellLink } from './ShellLink';
import { useShellChrome } from './shellChrome';

/** Sidebar groups. A collapsible group stays open while one of its items is the current page. */
export function SidebarNavGroups({ shell }: { shell: ShellData }) {
  const currentPath = filamentPath(useLocation().pathname);
  const { collapsed } = useShellChrome();

  return (
    <div className="flex flex-col gap-1 px-2 py-1">
      {shell.navigation.map((group, index) => {
        const groupIsActive = group.items.some((item) => isActivePath(item.active_paths, currentPath));
        const menu = (
          <ul className="flex flex-col gap-0.5">
            {group.items.map((item) => (
              <NavItem key={`${item.url ?? 'ghost'}${item.label}`} item={item} shell={shell} active={isActivePath(item.active_paths, currentPath)} collapsed={collapsed} />
            ))}
          </ul>
        );

        if (collapsed || !group.collapsible) {
          return (
            <div key={group.label ?? `group-${index}`}>
              {!collapsed && group.label ? <p className="truncate px-2 py-1 text-label font-medium text-foreground/80">{group.label}</p> : null}
              {menu}
            </div>
          );
        }

        return (
          <Collapsible key={groupIsActive ? `${group.label}-active` : (group.label ?? `group-${index}`)} defaultOpen={groupIsActive || !group.collapsed} persistKey={group.persist_key} forceOpen={groupIsActive}>
            <Collapsible.Trigger>
              <span className="truncate">{group.label}</span>
              <GroupChevron />
            </Collapsible.Trigger>
            <Collapsible.Content>{menu}</Collapsible.Content>
          </Collapsible>
        );
      })}
    </div>
  );
}

function GroupChevron() {
  const open = useCollapsibleOpen();
  return (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" className={`ml-auto size-3.5 shrink-0 transition-transform ${open ? 'rotate-90' : ''}`} aria-hidden="true">
      <path d="m9 18 6-6-6-6" />
    </svg>
  );
}

function NavItem({ item, shell, active, collapsed }: { item: ShellNavItem; shell: ShellData; active: boolean; collapsed: boolean }) {
  const row = `flex min-w-0 items-center gap-2 rounded-control px-2 py-2 text-control ${
    active ? 'bg-[color-mix(in_srgb,var(--color-primary)_12%,var(--color-surface))] text-primary' : 'text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,transparent)]'
  } ${collapsed ? 'justify-center' : ''}`;

  const body = (
    <>
      <NavIcon name={item.icon} className="size-4 shrink-0" />
      {collapsed ? null : <span className="truncate">{item.label}</span>}
      {collapsed ? null : item.badge === 'notifications' ? <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} /> : null}
      {collapsed ? null : item.badge === 'contact-submissions' ? <ContactSubmissionBadge initial={shell.badges.contact_submissions} /> : null}
    </>
  );

  const link = item.ghost ? (
    <span className={`${row} text-muted`} aria-disabled="true" data-nav-ghost="upgrading">
      {body}
      {collapsed ? null : <Badge>Upgrading</Badge>}
    </span>
  ) : (
    <ShellLink href={item.url ?? shell.urls.dashboard} className={row} aria-current={active ? 'page' : undefined} target={item.new_tab ? '_blank' : undefined} rel={item.new_tab ? 'noopener noreferrer' : undefined}>
      {body}
    </ShellLink>
  );

  if (!collapsed) {
    return <li>{link}</li>;
  }

  return (
    <li>
      <Tooltip label={item.ghost ? 'Upgrading' : item.label} side="right">
        {link}
      </Tooltip>
    </li>
  );
}
