import type { ReactNode } from 'react';
import { Avatar } from '../../components/laralcn/Avatar';
import { DropdownMenu } from '../../components/laralcn/DropdownMenu';
import { LogoutForm } from './LogoutForm';

/** Header avatar dropdown (<x-laralcn.dropdown-menu align="end">) with the Sign out form, as in each shell-open. */
export function AccountMenu({
  buttonClassName,
  avatarClassName,
  fallbackClassName,
  name,
  avatarUrl,
  logoutUrl,
  before,
  menuClassName,
}: {
  buttonClassName: string;
  avatarClassName: string;
  fallbackClassName?: string;
  name: string;
  avatarUrl: string | null;
  logoutUrl: string;
  before?: ReactNode;
  menuClassName?: string;
}) {
  return (
    <DropdownMenu
      align="end"
      className={menuClassName}
      trigger={
        <button type="button" className={buttonClassName} aria-label="Account menu">
          <Avatar className={avatarClassName} src={avatarUrl} alt={name} fallback={name.slice(0, 1).toUpperCase()} fallbackClassName={fallbackClassName} />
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
