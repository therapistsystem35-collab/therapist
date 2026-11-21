import { useLocation } from 'react-router-dom';
import { Badge } from '@/components/common/Badge';
import {
  SidebarCollapsibleGroup,
  SidebarGroup,
  SidebarGroupLabel,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebarCollapsed,
} from '@/components/common/layout/Sidebar';
import { shellPath, isActivePath } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { ContactSubmissionBadge, NotificationBadge } from './NavBadges';
import { NavIcon } from './NavIcon';
import { ShellLink } from './ShellLink';
import { t } from '@/lib/i18n/t';

/**
 * Sidebar groups. A collapsible group stays open while one of its items is the current page.
 * On the collapsed rail every group renders open, so every item keeps its icon.
 */
export function SidebarNavGroups({ shell }: { shell: ShellData }) {
  const currentPath = shellPath(useLocation().pathname);
  const collapsed = useSidebarCollapsed();

  return (
    <>
      {shell.navigation.map((group, index) => {
        const groupIsActive = group.items.some((item) => isActivePath(item.active_paths, currentPath));
        const menu = (
          <SidebarMenu>
            {group.items.map((item) => (
              <NavItem key={`${item.url ?? 'ghost'}${item.label}`} item={item} shell={shell} active={isActivePath(item.active_paths, currentPath)} collapsed={collapsed} />
            ))}
          </SidebarMenu>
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
  const label = item.ghost ? t('portal.shells_shared_sidebar_nav_groups.upgrading') : item.label;
  // Physio draws the notification count as a red pill at the end of the row, a sibling of the link.
  const physioBadge = shell.panel === 'physio' && item.badge === 'notifications';

  if (item.ghost) {
    return (
      <SidebarMenuItem>
        <SidebarMenuButton asChild tooltip={label}>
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
      <SidebarMenuButton asChild isActive={active} tooltip={label}>
        <ShellLink
          href={item.url ?? shell.urls.dashboard}
          aria-current={active ? 'page' : undefined}
          target={item.new_tab ? '_blank' : undefined}
          rel={item.new_tab ? 'noopener noreferrer' : undefined}
        >
          <NavIcon name={item.icon} size="sm" />
          <span className="truncate">{item.label}</span>
          {collapsed || physioBadge ? null : item.badge === 'notifications' ? <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} /> : null}
          {collapsed ? null : item.badge === 'contact-submissions' ? <ContactSubmissionBadge initial={shell.badges.contact_submissions} /> : null}
        </ShellLink>
      </SidebarMenuButton>
      {collapsed || !physioBadge ? null : <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} />}
    </SidebarMenuItem>
  );
}
