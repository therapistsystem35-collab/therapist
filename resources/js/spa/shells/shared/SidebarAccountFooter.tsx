import { Icon, LogOutIcon } from '@/components/common/icons';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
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
  const identity = (
    <>
      <Avatar shape="rounded" src={user.avatar_url} fallback={fallback} />
      {collapsed ? null : (
        <div className="min-w-0 flex-1">
          <p className="truncate text-control text-foreground">{user.name}</p>
          {user.email !== '' ? <p className="truncate text-label text-muted-foreground">{user.email}</p> : null}
        </div>
      )}
    </>
  );

  return (
    <div className="mt-auto border-t border-sidebar-border p-2">
      <div className={`flex items-center gap-2 ${collapsed ? 'flex-col' : ''}`}>
        {urls.settings ? (
          <ShellLink href={urls.settings} className="flex min-w-0 flex-1 items-center gap-2 rounded-md px-1 py-1 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground">
            {identity}
          </ShellLink>
        ) : (
          <div className="flex min-w-0 flex-1 items-center gap-2 px-1 py-1">{identity}</div>
        )}

        <LogoutForm action={urls.logout}>
          {collapsed ? (
            <Button variant="ghost" size="sm" iconOnly type="submit" aria-label={t('portal.shells_shared_sidebar_account_footer.sign_out')} icon={<Icon icon={LogOutIcon} />}>{t('portal.shells_shared_sidebar_account_footer.sign_out')}</Button>
          ) : (
            <Button variant="ghost" size="sm" type="submit" aria-label={t('portal.shells_shared_sidebar_account_footer.sign_out')} icon={<Icon icon={LogOutIcon} />}>{t('portal.shells_shared_sidebar_account_footer.sign_out')}</Button>
          )}
        </LogoutForm>
      </div>
    </div>
  );
}
