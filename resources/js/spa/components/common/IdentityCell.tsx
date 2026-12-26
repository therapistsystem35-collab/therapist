import type { ReactNode } from 'react';
import { Avatar, type AvatarTone } from '@/components/common/Avatar';
import { PanelLink } from '@/lib/navigation/PanelLink';

export interface IdentityCellProps {
  name: ReactNode;
  /** Second line: a role, an email, a plan. */
  subtitle?: ReactNode;
  /** Letters shown until the photo loads, or when there is none. Taken from a plain-text name when left out. */
  initials?: string;
  src?: string | null;
  /** Makes the name a link to a panel page. */
  to?: string;
  size?: 'sm' | 'md';
  /** Avatar fallback color: letter-stable `auto` (default), or one fixed tone. */
  tone?: AvatarTone;
}

const initialsFrom = (name: string) => name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0].toUpperCase()).join('');

/**
 * Avatar, name and a muted second line, for the first cell of a table row or a list item. Replaces the
 * flex-column-with-gap markup that twelve pages copied.
 */
export function IdentityCell({ name, subtitle, initials, src, to, size = 'sm', tone = 'auto' }: IdentityCellProps) {
  const hasSubtitle = subtitle !== undefined && subtitle !== null && subtitle !== '';
  const letters = initials ?? (typeof name === 'string' ? initialsFrom(name) : undefined);

  return (
    <span className="flex min-w-0 items-center gap-3">
      <Avatar src={src} fallback={letters} seed={letters ?? (typeof name === 'string' ? name : undefined)} size={size} tone={tone} />
      <span className="grid min-w-0 gap-0.5">
        {to !== undefined ? (
          <PanelLink to={to} className="truncate font-medium text-foreground underline-offset-2 hover:underline focus-visible:shadow-focus">
            {name}
          </PanelLink>
        ) : (
          <span className="truncate font-medium text-foreground">{name}</span>
        )}
        {hasSubtitle ? <span className="truncate text-label text-muted-foreground">{subtitle}</span> : null}
      </span>
    </span>
  );
}
