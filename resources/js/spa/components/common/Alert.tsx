import type { ReactNode } from 'react';
import { Alert as UiAlert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Icon } from '@/components/common/icons/Icon';
import type { IconComponent } from '@/components/common/icons/registry';

export type AlertTone = 'neutral' | 'success' | 'warning' | 'danger';

const VARIANT = {
  neutral: 'default',
  success: 'success',
  warning: 'warning',
  danger: 'destructive',
} as const satisfies Record<AlertTone, string>;

/** Notice, on shadcn's Alert. Tone, an optional leading icon, title, and the message. */
export function Alert({ tone = 'neutral', icon, title, children }: { tone?: AlertTone; icon?: IconComponent; title?: ReactNode; children?: ReactNode }) {
  return (
    <UiAlert variant={VARIANT[tone]}>
      {icon ? <Icon icon={icon} /> : null}
      {title !== undefined && title !== null && title !== '' && <AlertTitle>{title}</AlertTitle>}
      {children !== undefined && children !== null && children !== false && (
        <AlertDescription>
          {/* One grid item, so inline text and links in the message stay on one line. */}
          <div>{children}</div>
        </AlertDescription>
      )}
    </UiAlert>
  );
}
