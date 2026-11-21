import { Alert } from '@/components/common/Alert';
import { OUTLINE_ICONS } from '@/components/common/icons/registry';
import { Text } from '@/components/common/Text';
import { Cluster } from '@/components/common/layout/layout';
import { t } from '../lib/i18n/t';
import { useTheme } from '../lib/theme/useTheme';
import type { ShellData } from '../lib/shell/types';
import { AppShell } from './shared/AppShell';
import { ShellFrame } from './shared/ShellFrame';
import { ShellLink } from './shared/ShellLink';

/** Admin chrome: no top bar, so pages start at the top. The theme (Colored / White / Dark) is picked on the settings page. */
export function AdminShell() {
  return (
    <ShellFrame panel="admin" brand="TheraLink">
      {(shell) => <AdminChrome shell={shell} />}
    </ShellFrame>
  );
}

function AdminChrome({ shell }: { shell: ShellData }) {
  const { theme } = useTheme('admin');

  return <AppShell shell={shell} width="default" header="none" theme={theme} mobile="more" tabletRail notice={shell.maintenance_mode === true ? <MaintenanceBanner settingsUrl={shell.urls.settings} /> : null} />;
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
