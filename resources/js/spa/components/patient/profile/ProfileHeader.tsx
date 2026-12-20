import { t } from '@/lib/i18n/t';
import { profileTitleClass } from './profileClasses';

export function ProfileHeader() {
  return (
    <h1 className={profileTitleClass} data-pt="page-title">
      {t('patient.profile_page.profile')}
    </h1>
  );
}
