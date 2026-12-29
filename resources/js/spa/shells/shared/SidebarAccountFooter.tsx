import { useCompactAdmin } from '@/lib/kit/adminKit';
import { Icon, LogOutIcon } from '@/components/common/icons';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
import { Ltr } from '@/components/common/Ltr';
import { cn } from '@/lib/cn';
import { useSidebarCollapsed } from '@/components/common/layout/Sidebar';
import type { ShellData } from '../../lib/shell/types';
import { LogoutForm } from './LogoutForm';
import { ShellLink } from './ShellLink';
import { t } from '@/lib/i18n/t';

/** Name, email, and sign out at the bottom of the sidebar. The copy hides when the sidebar is collapsed. */
export function SidebarAccountFooter({ shell }: { shell: ShellData }) {
  const compact = useCompactAdmin();
  const collapsed = useSidebarCollapsed();
  const { user, urls } = shell;
  const fallback = user.name.slice(0, 1).toUpperCase();
  const physio = shell.panel === 'physio';
  // Admin: the full name and email on hover, where the sidebar truncates them.
  const admin = shell.panel === 'admin';
  // Admin's rail matches Physio's: the same footer and sign-out button.
  const rail = physio || admin;
  const identity = (
    <>
      <Avatar shape="rounded" src={user.avatar_url} fallback={fallback} />
      {collapsed ? null : (
        <div className="min-w-0 flex-1">
          <p title={admin ? user.name : undefined} className="truncate text-sm font-(weight:--shell-account-name-weight) text-foreground">{user.name}</p>
          {user.email !== '' ? <p title={admin ? user.email : undefined} className={cn('truncate text-label', rail ? 'text-sidebar-foreground/75' : 'text-muted-foreground')}><Ltr>{user.email}</Ltr></p> : null}
        </div>
      )}
    </>
  );
  const identityClass = 'flex min-w-0 flex-1 items-center gap-(--shell-account-gap) rounded-(--shell-account-radius) px-(--shell-account-pad-x) py-(--shell-account-pad-y) [&_[data-slot=avatar]]:rounded-(--shell-account-avatar-radius) [&_[data-slot=avatar-fallback]]:rounded-(--shell-account-avatar-radius)';
  const signOutLabel = t('portal.shells_shared_sidebar_account_footer.sign_out');
  // Physio's sign out is a bordered white button that turns red on hover; collapsed it is a 32px square.
  // The kit Button takes no className, so it is styled from its wrapper.
  const physioSignOut = cn(
    'flex [&>button]:min-h-(--shell-signout-min-h) [&>button]:rounded-(--shell-signout-radius) [&>button]:border [&>button]:border-sidebar-border [&>button]:bg-(--signout-bg) [&>button]:px-(--shell-signout-pad-x) [&>button]:py-(--shell-signout-pad-y) [&>button]:text-(length:--shell-signout-font) [&>button]:font-medium [&>button]:text-(--signout-fg) hover:[&>button]:border-soft-danger-border hover:[&>button]:bg-soft-danger hover:[&>button]:text-physio-danger',
    collapsed && '[&>button]:w-(--shell-signout-min-h) [&>button]:px-0',
  );

  return (
    <div className={cn('mt-auto border-t border-sidebar-border p-2', rail && 'pt-2.5')}>
      <div className={`flex items-center gap-2 ${collapsed ? 'flex-col' : ''}`}>
        {urls.settings ? (
          <ShellLink href={urls.settings} aria-label={collapsed ? user.name : undefined} className={`${identityClass} hover:bg-sidebar-accent hover:text-sidebar-accent-foreground`}>
            {identity}
          </ShellLink>
        ) : (
          <div className={identityClass}>{identity}</div>
        )}

        <LogoutForm action={urls.logout}>
          {rail ? (
            <div className={physioSignOut}>
              <Button variant="ghost" size="sm" type="submit" aria-label={signOutLabel} icon={<Icon icon={LogOutIcon} />}>
                {collapsed ? null : signOutLabel}
              </Button>
            </div>
          ) : collapsed || compact ? (
            <Button variant="ghost" size="sm" iconOnly type="submit" title={signOutLabel} aria-label={signOutLabel} icon={<Icon icon={LogOutIcon} />}>{signOutLabel}</Button>
          ) : (
            <Button variant="ghost" size="sm" type="submit" aria-label={signOutLabel} icon={<Icon icon={LogOutIcon} />}>{signOutLabel}</Button>
          )}
        </LogoutForm>
      </div>
    </div>
  );
}
