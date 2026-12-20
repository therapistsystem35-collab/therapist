import { useLocation } from 'react-router-dom';
import { Badge } from '@/components/common/Badge';
import { Icon, LockIcon } from '@/components/common/icons';
import {
  SidebarCollapsibleGroup,
  SidebarGroup,
  SidebarGroupLabel,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebarCollapsed,
} from '@/components/common/layout/Sidebar';
import { adminSectionPath, adminNavLabel, splitDeveloperItems } from '@/lib/admin/nav';
import { shellPath, isActivePath } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { ContactSubmissionBadge, NotificationBadge } from './NavBadges';
import { NavIcon } from './NavIcon';
import { interceptPlanLockClick, usePlanLock } from './PlanLockDialog';
import { ShellLink } from './ShellLink';
import { t } from '@/lib/i18n/t';

/**
 * Sidebar groups. A collapsible group stays open while one of its items is the current page.
 * On the collapsed rail every group renders open, so every item keeps its icon.
 */
export function SidebarNavGroups({ shell }: { shell: ShellData }) {
  const path = shellPath(useLocation().pathname);
  const currentPath = shell.panel === 'admin' ? adminSectionPath(path) : path;
  const collapsed = useSidebarCollapsed();
  // Admin only: Whish Pay and Seeds sit at the end of System under a "Developer" label.
  const { groups, developer, hostIndex } = shell.panel === 'admin' ? splitDeveloperItems(shell.navigation) : { groups: shell.navigation, developer: [], hostIndex: -1 };

  return (
    <>
      {groups.map((group, index) => {
        const extra = index === hostIndex ? developer : [];
        const groupIsActive = [...group.items, ...extra].some((item) => isActivePath(item.active_paths, currentPath));
        const menu = (
          <>
            <SidebarMenu>
              {group.items.map((item) => (
                <NavItem key={`${item.url ?? 'ghost'}${item.label}`} item={item} shell={shell} active={isActivePath(item.active_paths, currentPath)} collapsed={collapsed} />
              ))}
            </SidebarMenu>
            {extra.length > 0 ? (
              <div data-slot="nav-developer" role="group" aria-label={t('admin.shell.developer')}>
                {collapsed ? <hr className="mx-2 my-1 border-sidebar-border" /> : <p className="px-2 pt-3 pb-1 text-xs font-medium text-sidebar-foreground/70">{t('admin.shell.developer')}</p>}
                <SidebarMenu>
                  {extra.map((item) => (
                    <NavItem key={`${item.url ?? 'ghost'}${item.label}`} item={item} shell={shell} active={isActivePath(item.active_paths, currentPath)} collapsed={collapsed} />
                  ))}
                </SidebarMenu>
              </div>
            ) : null}
          </>
        );

        if (collapsed || !group.collapsible || !group.label) {
          return (
            <SidebarGroup key={group.label ?? `group-${index}`}>
              {group.label ? <SidebarGroupLabel>{group.label}</SidebarGroupLabel> : null}
              {menu}
            </SidebarGroup>
          );
        }

        return (
          <SidebarCollapsibleGroup
            key={groupIsActive ? `${group.label}-active` : group.label}
            label={group.label}
            defaultOpen={groupIsActive || !group.collapsed}
            persistKey={group.persist_key}
            forceOpen={groupIsActive}
          >
            {menu}
          </SidebarCollapsibleGroup>
        );
      })}
    </>
  );
}

function NavItem({ item, shell, active, collapsed }: { item: ShellNavItem; shell: ShellData; active: boolean; collapsed: boolean }) {
  const panel = shell.panel === 'patient' ? undefined : shell.panel;
  const shown = shell.panel === 'admin' ? adminNavLabel(item, t) : item.label;
  const label = item.ghost ? t('portal.shells_shared_sidebar_nav_groups.upgrading') : shown;
  const planLock = usePlanLock();
  // Physio draws the notification count as a red pill at the end of the row, a sibling of the link.
  const physioBadge = shell.panel === 'physio' && item.badge === 'notifications';
  const locked = item.plan_lock ?? null;
  const tooltip = locked ? `${label} · ${locked.chip}` : label;

  if (item.ghost) {
    return (
      <SidebarMenuItem>
        <SidebarMenuButton asChild tooltip={label} panel={panel}>
          <span aria-disabled="true" data-nav-ghost="upgrading">
            <NavIcon name={item.icon} size="sm" />
            {collapsed ? null : <span className="truncate">{item.label}</span>}
            {collapsed ? null : <Badge>{t('portal.shells_shared_sidebar_nav_groups.upgrading')}</Badge>}
          </span>
        </SidebarMenuButton>
      </SidebarMenuItem>
    );
  }

  return (
    <SidebarMenuItem>
      <SidebarMenuButton asChild isActive={active} tooltip={tooltip} panel={panel}>
        <ShellLink
          href={item.url ?? shell.urls.dashboard}
          aria-current={active ? 'page' : undefined}
          aria-haspopup={locked ? 'dialog' : undefined}
          target={item.new_tab ? '_blank' : undefined}
          rel={item.new_tab ? 'noopener noreferrer' : undefined}
          onClick={interceptPlanLockClick(locked, planLock.open)}
        >
          {locked ? <Icon icon={LockIcon} size="sm" /> : <NavIcon name={item.icon} size="sm" />}
          <span className="truncate">{shown}</span>
          {collapsed || !locked ? null : <Badge tone="outline">{locked.chip}</Badge>}
          {collapsed || physioBadge || locked ? null : item.badge === 'notifications' ? <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} /> : null}
          {collapsed || locked ? null : item.badge === 'contact-submissions' ? <ContactSubmissionBadge initial={shell.badges.contact_submissions} /> : null}
        </ShellLink>
      </SidebarMenuButton>
      {collapsed || !physioBadge || locked ? null : <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} />}
    </SidebarMenuItem>
  );
}
