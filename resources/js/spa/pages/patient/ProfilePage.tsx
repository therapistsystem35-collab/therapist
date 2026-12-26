import { ProfileScreen } from '@/components/patient/profile/ProfileScreen';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

export function ProfilePage() {
  usePageMeta({ title: t('patient.profile_page.profile') });
  return <ProfileScreen />;
}
