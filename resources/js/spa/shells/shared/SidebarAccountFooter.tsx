import { Icon, LogOutIcon } from '@/components/common/icons';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
import { cn } from '@/lib/cn';
import { useSidebarCollapsed } from '@/components/common/layout/Sidebar';
import type { ShellData } from '../../lib/shell/types';
import { LogoutForm } from './LogoutForm';
import { ShellLink } from './ShellLink';
import { t } from '@/lib/i18n/t';

/** Name, email, and sign out at the bottom of the sidebar. The copy hides when the sidebar is collapsed. */
export function SidebarAccountFooter({ shell }: { shell: ShellData }) {
  const collapsed = useSidebarCollapsed();
  const { user, urls } = shell;
  const fallback = user.name.slice(0, 1).toUpperCase();
  const physio = shell.panel === 'physio';
  const identity = (
    <>
      <Avatar shape="rounded" src={user.avatar_url} fallback={fallback} />
      {collapsed ? null : (
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-(weight:--shell-account-name-weight) text-foreground">{user.name}</p>
          {user.email !== '' ? <p className={cn('truncate text-label', physio ? 'text-sidebar-foreground/75' : 'text-muted-foreground')}>{user.email}</p> : null}
        </div>
      )}
    </>
  );
  const identityClass = 'flex min-w-0 flex-1 items-center gap-(--shell-account-gap) rounded-(--shell-account-radius) px-(--shell-account-pad-x) py-(--shell-account-pad-y) [&_[data-slot=avatar]]:rounded-(--shell-account-avatar-radius) [&_[data-slot=avatar-fallback]]:rounded-(--shell-account-avatar-radius)';
  const signOutLabel = t('portal.shells_shared_sidebar_account_footer.sign_out');
  // Physio's sign out is a bordered white button that turns red on hover; collapsed it is a 32px square.
  const physioSignOut = cn(
    'min-h-(--shell-signout-min-h) rounded-(--shell-signout-radius) border border-sidebar-border bg-(--signout-bg) px-(--shell-signout-pad-x) py-(--shell-signout-pad-y) text-(length:--shell-signout-font) font-medium text-(--signout-fg) hover:border-soft-danger-border hover:bg-soft-danger hover:text-physio-danger',
    collapsed && 'w-(--shell-signout-min-h) px-0',
  );

  return (
    <div className={cn('mt-auto border-t border-sidebar-border p-2', physio && 'pt-2.5')}>
      <div className={`flex items-center gap-2 ${collapsed ? 'flex-col' : ''}`}>
        {urls.settings ? (
          <ShellLink href={urls.settings} className={`${identityClass} hover:bg-sidebar-accent hover:text-sidebar-accent-foreground`}>
            {identity}
          </ShellLink>
        ) : (
          <div className={identityClass}>{identity}</div>
        )}

        <LogoutForm action={urls.logout}>
          {physio ? (
            <Button variant="ghost" size="sm" type="submit" aria-label={signOutLabel} icon={<Icon icon={LogOutIcon} />} className={physioSignOut}>
              {collapsed ? null : signOutLabel}
            </Button>
          ) : collapsed ? (
            <Button variant="ghost" size="sm" iconOnly type="submit" aria-label={signOutLabel} icon={<Icon icon={LogOutIcon} />}>{signOutLabel}</Button>
          ) : (
            <Button variant="ghost" size="sm" type="submit" aria-label={signOutLabel} icon={<Icon icon={LogOutIcon} />}>{signOutLabel}</Button>
          )}
        </LogoutForm>
      </div>
    </div>
  );
}
