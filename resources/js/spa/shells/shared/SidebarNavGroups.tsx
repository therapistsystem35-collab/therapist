import { useLocation } from 'react-router-dom';
import { Collapsible, useCollapsibleOpen } from '../../components/ui/Collapsible';
import {
  SidebarGroup,
  SidebarGroupLabel,
  SidebarMenu,
  SidebarMenuBadge,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarMenuLink,
} from '../../components/laralcn/Sidebar';
import { cn } from '../../lib/cn';
import { filamentPath, isActivePath } from '../../lib/shell/paths';
import type { ShellData, ShellNavItem } from '../../lib/shell/types';
import { ContactSubmissionBadge, NotificationBadge } from './NavBadges';
import { RawSvg } from './RawSvg';
import { ShellLink } from './ShellLink';

/** filament/shared/laralcn/sidebar-nav-groups.blade.php */
export function SidebarNavGroups({ shell }: { shell: ShellData }) {
  const currentPath = filamentPath(useLocation().pathname);

  return (
    <>
      {shell.navigation.map((group, index) => {
        const groupIsActive = group.items.some((item) => isActivePath(item.active_paths, currentPath));
        const menu = (
          <SidebarMenu>
            {group.items.map((item) => (
              <NavItem key={`${item.url ?? 'ghost'}${item.label}`} item={item} shell={shell} active={isActivePath(item.active_paths, currentPath)} />
            ))}
          </SidebarMenu>
        );

        return (
          <SidebarGroup key={group.label ?? `group-${index}`} className="p-0 px-2 py-0.5">
            {group.collapsible ? (
              <Collapsible
                // key: re-evaluate forceOpen when the active group changes (Blade re-renders per request).
                key={groupIsActive ? 'active' : 'idle'}
                defaultOpen={groupIsActive || !group.collapsed}
                persistKey={group.persist_key}
                forceOpen={groupIsActive}
              >
                <Collapsible.Trigger>
                  <span className="truncate">{group.label}</span>
                  <GroupChevron />
                </Collapsible.Trigger>
                <Collapsible.Content>{menu}</Collapsible.Content>
              </Collapsible>
            ) : (
              <>
                {group.label ? <SidebarGroupLabel>{group.label}</SidebarGroupLabel> : null}
                {menu}
              </>
            )}
          </SidebarGroup>
        );
      })}
    </>
  );
}

function GroupChevron() {
  const open = useCollapsibleOpen();
  return (
    <svg
      xmlns="http://www.w3.org/2000/svg"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      className={cn('ml-auto size-3.5 shrink-0 transition-transform duration-200 ease-out', open ? 'rotate-90' : '')}
      aria-hidden="true"
    >
      <path d="m9 18 6-6-6-6" />
    </svg>
  );
}

function NavItem({ item, shell, active }: { item: ShellNavItem; shell: ShellData; active: boolean }) {
  return (
    <SidebarMenuItem>
      {item.ghost ? (
        <>
          <SidebarMenuButton isActive={false} tooltip="Upgrading" disabled aria-disabled="true" data-nav-ghost="upgrading">
            <RawSvg svg={item.icon_svg} className="size-4 shrink-0" />
            <span>{item.label}</span>
          </SidebarMenuButton>
          <SidebarMenuBadge className="tl-nav-upgrading-badge">Upgrading</SidebarMenuBadge>
        </>
      ) : (
        <SidebarMenuLink
          href={item.url ?? undefined}
          isActive={active}
          tooltip={item.label}
          target={item.new_tab ? '_blank' : undefined}
          rel={item.new_tab ? 'noopener noreferrer' : undefined}
          renderLink={({ href, ...props }) => <ShellLink href={String(href)} {...props} />}
        >
          <RawSvg svg={item.icon_svg} className="size-4 shrink-0" />
          <span>{item.label}</span>
        </SidebarMenuLink>
      )}
      {item.badge === 'notifications' && <NotificationBadge panel={shell.panel} initial={shell.badges.notifications} />}
      {item.badge === 'contact-submissions' && <ContactSubmissionBadge initial={shell.badges.contact_submissions} />}
    </SidebarMenuItem>
  );
}
