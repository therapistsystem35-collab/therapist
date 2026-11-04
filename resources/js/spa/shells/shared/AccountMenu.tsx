import { useRef, type ReactNode } from 'react';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { LogoutForm } from './LogoutForm';
import { t } from '@/lib/i18n/t';

/** Header avatar menu. Sign out posts the panel logout form. `before` holds extra menu items. */
export function AccountMenu({
  name,
  avatarUrl,
  logoutUrl,
  before,
}: {
  name: string;
  avatarUrl: string | null;
  logoutUrl: string;
  before?: ReactNode;
}) {
  const logoutRef = useRef<HTMLFormElement>(null);

  return (
    <>
      <DropdownMenu
        align="end"
        label={t('portal.shells_shared_account_menu.account_menu')}
        trigger={
          <Button
            variant="ghost"
            size="sm"
            iconOnly
            aria-label={t('portal.shells_shared_account_menu.account_menu')}
            icon={<Avatar src={avatarUrl} alt="" fallback={name.slice(0, 1).toUpperCase()} />}
          >{t('portal.shells_shared_account_menu.account_menu')}</Button>
        }
      >
        {before}
        {before ? <DropdownMenuSeparator /> : null}
        <DropdownMenuItem onSelect={() => logoutRef.current?.requestSubmit()}>{t('portal.shells_shared_account_menu.sign_out')}</DropdownMenuItem>
      </DropdownMenu>
      <LogoutForm ref={logoutRef} action={logoutUrl} />
    </>
  );
}
