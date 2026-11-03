import type { ReactNode } from 'react';
import { Button } from './Button';
import { Icon, InfoIcon } from './icons';
import { Popover } from './Popover';

/** Click, tap, or keyboard popover behind an info icon. */
export function InfoTip({ label = 'More info', id, children }: { label?: string; id?: string; children: ReactNode }) {
  return (
    <Popover
      id={id}
      label={label}
      width="sm"
      trigger={(
        <Button variant="ghost" size="sm" iconOnly type="button" icon={<Icon icon={InfoIcon} />}>
          {label}
        </Button>
      )}
    >
      {children}
    </Popover>
  );
}
