import { AdminListHistory, AdminScrollPosition } from '@/lib/admin/listState';
import { useLocation } from 'react-router-dom';
import type { MouseEvent } from 'react';
import { Alert } from '@/components/common/Alert';
import { OUTLINE_ICONS } from '@/components/common/icons/registry';
import { Text } from '@/components/common/Text';
import { Cluster } from '@/components/common/layout/layout';
import { AdminKitProvider, useCompactAdmin } from '@/lib/kit/adminKit';
import { t } from '../lib/i18n/t';
import { useTheme } from '../lib/theme/useTheme';
import type { ShellData } from '../lib/shell/types';
import { AppShell } from './shared/AppShell';
import { ShellFrame } from './shared/ShellFrame';
import { ShellLink } from './shared/ShellLink';

/** Admin chrome: no top bar, so pages start at the top. The theme (Colored / White / Dark) is picked on the settings page. */
export function AdminShell() {
  const { pathname } = useLocation();
  const compact = !/\/(leads|whatsapp-messages)\/?$/i.test(pathname);
  return (
    <AdminKitProvider compact={compact}>
      <AdminListHistory>
        <ShellFrame panel="admin" brand="TheraLink">
          {(shell) => <AdminChrome shell={shell} />}
        </ShellFrame>
      </AdminListHistory>
    </AdminKitProvider>
  );
}

function AdminChrome({ shell }: { shell: ShellData }) {
  const { theme } = useTheme('admin');
  const compact = useCompactAdmin();
  // Every admin page fills the space beside the sidebar. WhatsApp Messages (frozen) keeps its 80rem column.
  const { pathname } = useLocation();
  const capped = /\/whatsapp-messages\/?$/i.test(pathname);

  return (
    <>
      <SkipLink />
      {compact && <AdminScrollPosition />}
      <AppShell shell={shell} width={capped ? 'default' : 'full'} header="none" theme={theme} mobile="more" tabletRail notice={shell.maintenance_mode === true ? <MaintenanceBanner settingsUrl={shell.urls.settings} /> : null} />
    </>
  );
}

/** Off screen until a keyboard focuses it, then the first thing on the page. */
const SKIP_LINK =
  'fixed start-2 z-100 rounded-md bg-background px-4 py-2 text-[0.875rem] font-semibold text-foreground shadow-card [inset-block-start:0.5rem] [transform:translateY(-200%)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:[transform:none]';

/** First tab stop: moves focus past the sidebar to the page's `main`. */
function SkipLink() {
  const skip = (event: MouseEvent<HTMLAnchorElement>) => {
    const main = document.querySelector<HTMLElement>('main');
    if (main === null) {
      return;
    }
    event.preventDefault();
    main.setAttribute('tabindex', '-1');
    main.focus();
  };

  return (
    <a href="#main" data-slot="skip-link" className={SKIP_LINK} onClick={skip}>
      {t('admin.shell.skip_to_content')}
    </a>
  );
}

/** Shown while maintenance mode is on (main: maintenance-banner.blade.php). */
function MaintenanceBanner({ settingsUrl }: { settingsUrl: string | null }) {
  return (
    <Alert tone="warning" icon={OUTLINE_ICONS['exclamation-triangle']}>
      <Cluster>
        <Text as="span" tone="inherit" weight="semibold">{t('admin.shell.maintenance_mode_is_on')}</Text>
        {settingsUrl ? (
          <ShellLink href={settingsUrl}>
            <Text as="span" tone="inherit" weight="semibold">{t('admin.shell.settings')}</Text>
          </ShellLink>
        ) : null}
      </Cluster>
    </Alert>
  );
}
