import { Link } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Cluster } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import { useMe } from '@/lib/auth/useMe';
import { t } from '@/lib/i18n/t';

/** Shown on every page once the grace is over: the account can be read and renewed, nothing else. */
export function ReadOnlyBanner() {
  const { data } = useMe();

  if (data?.subscription?.locked_out !== true) {
    return null;
  }

  return (
    <Alert tone="warning">
      <Cluster>
        <Text as="span" tone="inherit" weight="semibold">{t('physio.shell_physio_shell.plan_ended_read_only')}</Text>
        <Link to="/physio-dashboard/subscription">
          <Text as="span" tone="inherit" weight="semibold">{t('physio.shell_global_popups.renew_now')}</Text>
        </Link>
      </Cluster>
    </Alert>
  );
}
