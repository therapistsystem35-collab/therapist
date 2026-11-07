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
}

/** The top of a record page: an optional back link, then the identity, badges and actions of `DetailHeader`. */
export function EntityHeader({ back, ...header }: EntityHeaderProps) {
  return (
    <div className="grid gap-3">
      {back !== undefined ? (
        <div>
          <ButtonLink to={back.to} variant="ghost" size="sm" icon={<Icon icon={ChevronLeftIcon} />}>
            {back.label}
          </ButtonLink>
        </div>
      ) : null}
      <DetailHeader {...header} />
    </div>
  );
}
