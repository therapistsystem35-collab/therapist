import type { ReactNode } from 'react';
import { ButtonLink } from '@/components/common/Button';
import { ChevronLeftIcon, Icon } from '@/components/common/icons';
import { DetailHeader } from './DetailHeader';

export interface EntityHeaderProps {
  /** A way back to the list this record came from. */
  back?: { to: string; label: string };
  avatar?: ReactNode;
  title: ReactNode;
  meta?: ReactNode;
  badges?: ReactNode;
  actions?: ReactNode;
  inline?: boolean;
  /** `identity`: the admin detail header (see DetailHeader). Default unchanged. */
  layout?: 'default' | 'identity';
}

/**
 * A link back to the list a record came from. A real link, not a button that navigates, so it can be opened in a new
 * tab. `EntityHeader` shows it above the identity; a page uses it alone while the record is still loading or failed.
 */
export function BackLink({ to, label }: { to: string; label: string }) {
  return (
    <div>
      <ButtonLink to={to} variant="ghost" size="sm" icon={<Icon icon={ChevronLeftIcon} />}>
        {label}
      </ButtonLink>
    </div>
  );
}

/** The top of a record page: an optional back link, then the identity, badges and actions of `DetailHeader`. */
export function EntityHeader({ back, ...header }: EntityHeaderProps) {
  return (
    <div className="grid gap-3">
      {back !== undefined ? <BackLink to={back.to} label={back.label} /> : null}
      <DetailHeader {...header} />
    </div>
  );
}
