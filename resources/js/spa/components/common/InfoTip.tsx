import type { ReactNode } from 'react';
import { Button } from './Button';
import { Icon, InfoIcon } from './icons';
import { Popover } from './Popover';
import { useT } from '@/lib/i18n/I18nProvider';

/** Click, tap, or keyboard popover behind an info icon. */
export function InfoTip({ label, id, children }: { label?: string; id?: string; children: ReactNode }) {
  const { t } = useT();
  label ??= t('kit.more_info');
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
