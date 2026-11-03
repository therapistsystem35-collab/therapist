import type { ReactNode } from 'react';
import { Avatar } from '@/components/common/Avatar';
import { Button } from '@/components/common/Button';
import { DropdownMenu } from '@/components/common/DropdownMenu';
import { LogoutForm } from './LogoutForm';

/** Header avatar menu. Sign out posts the panel logout form. */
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
  return (
    <DropdownMenu
      align="end"
      trigger={
        <Button
          variant="ghost"
          size="sm"
          iconOnly
          aria-label="Account menu"
          icon={<Avatar src={avatarUrl} alt="" fallback={name.slice(0, 1).toUpperCase()} />}
        >
          Account menu
        </Button>
      }
    >
      {before}
      <LogoutForm action={logoutUrl}>
        <Button variant="ghost" size="sm" type="submit">
          Sign out
        </Button>
      </LogoutForm>
    </DropdownMenu>
  );
}
