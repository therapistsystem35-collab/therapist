import { useRef, type ReactNode } from 'react';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { Icon, LogOutIcon } from '@/components/common/icons';
import { LogoutForm } from './LogoutForm';
import { t } from '@/lib/i18n/t';

/** Production Physio avatar: a 44px target below 1024px, 32px from there, with a 2px accent ring on the picture. */
const PHYSIO_TRIGGER =
  'flex [&>button]:size-(--shell-avatar-btn) [&>button]:rounded-full [&>button_[data-slot=avatar]]:size-(--shell-avatar) [&>button_[data-slot=avatar]]:ring-2 [&>button_[data-slot=avatar]]:ring-primary/28';

/** Header avatar menu. Sign out posts the panel logout form. `before` holds extra menu items; `physio` is the Physio avatar. */
export function AccountMenu({
  name,
  avatarUrl,
  logoutUrl,
  before,
  physio = false,
}: {
  name: string;
  avatarUrl: string | null;
  logoutUrl: string;
  before?: ReactNode;
  physio?: boolean;
}) {
  const logoutRef = useRef<HTMLFormElement>(null);

  return (
    <>
      <div className={physio ? PHYSIO_TRIGGER : 'contents'}>
        <DropdownMenu
          align="end"
          appearance={physio ? 'account' : 'default'}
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
          <DropdownMenuItem icon={physio ? <Icon icon={LogOutIcon} mirrored /> : undefined} onSelect={() => logoutRef.current?.requestSubmit()}>{t('portal.shells_shared_account_menu.sign_out')}</DropdownMenuItem>
        </DropdownMenu>
      </div>
      <LogoutForm ref={logoutRef} action={logoutUrl} />
    </>
  );
}
