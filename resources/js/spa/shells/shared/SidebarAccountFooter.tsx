import { ArrowRightOnRectangleIcon } from '@heroicons/react/24/outline';
import { Avatar } from '../../components/laralcn/Avatar';
import { SidebarFooter } from '../../components/laralcn/Sidebar';
import type { ShellData } from '../../lib/shell/types';
import { LogoutForm } from './LogoutForm';
import { ShellLink } from './ShellLink';

/** filament/shared/laralcn/sidebar-account-footer.blade.php */
export function SidebarAccountFooter({ shell }: { shell: ShellData }) {
  const { user, urls } = shell;
  const fallback = user.name.slice(0, 1).toUpperCase();
  const identity = (
    <>
      <Avatar className="laralcn-sidebar-account-avatar size-8 shrink-0 rounded-lg" src={user.avatar_url} fallback={fallback} />
      <div className="laralcn-sidebar-account-copy min-w-0 flex-1 group-data-[collapsible=icon]:hidden">
        <p className="laralcn-sidebar-account-name truncate">{user.name}</p>
        {user.email !== '' ? <p className="laralcn-sidebar-account-email truncate">{user.email}</p> : null}
      </div>
    </>
  );

  return (
    <SidebarFooter className="laralcn-sidebar-account-footer">
      <div className="laralcn-sidebar-account">
        {urls.settings ? (
          <ShellLink href={urls.settings} className="laralcn-sidebar-account-identity laralcn-sidebar-account-identity--link">
            {identity}
          </ShellLink>
        ) : (
          <div className="laralcn-sidebar-account-identity">{identity}</div>
        )}

        <LogoutForm action={urls.logout} className="laralcn-sidebar-logout-form shrink-0">
          <button type="submit" className="laralcn-sidebar-logout-btn" title="Sign out" aria-label="Sign out">
            <ArrowRightOnRectangleIcon className="size-4 shrink-0" aria-hidden="true" />
            <span className="laralcn-sidebar-logout-label group-data-[collapsible=icon]:hidden">Sign out</span>
          </button>
        </LogoutForm>
      </div>
    </SidebarFooter>
  );
}
