import { ProfileScreen } from '@/components/patient/profile/ProfileScreen';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/**
 * Patient profile. The markup is the production Filament page's, in components/patient/profile (patient-scoped, drawn by
 * styles/patient/profile.css); this page sets the title and mounts it.
 */
export function ProfilePage() {
  usePageMeta({ title: t('patient.profile_page.profile') });
  return <ProfileScreen />;
}
