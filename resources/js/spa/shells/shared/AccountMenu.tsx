import type { ReactNode } from 'react';
import { Avatar } from '../../components/ui/Avatar';
import { DropdownMenu } from '../../components/ui/DropdownMenu';
import { LogoutForm } from './LogoutForm';

/** Header avatar dropdown with the Sign out form. */
export function AccountMenu({
  buttonClassName,
  name,
  avatarUrl,
  logoutUrl,
  before,
}: {
  buttonClassName: string;
  name: string;
  avatarUrl: string | null;
  logoutUrl: string;
  before?: ReactNode;
}) {
  return (
    <DropdownMenu
      align="end"
      trigger={
        <button type="button" className={buttonClassName} aria-label="Account menu">
          <Avatar src={avatarUrl} alt={name} fallback={name.slice(0, 1).toUpperCase()} />
        </button>
      }
    >
      {before}
      <LogoutForm action={logoutUrl} className="w-full">
        <button type="submit" className="flex w-full items-center gap-2 whitespace-nowrap rounded-sm px-3 py-2 text-sm hover:bg-accent hover:text-accent-foreground">
          Sign out
        </button>
      </LogoutForm>
    </DropdownMenu>
  );
}
