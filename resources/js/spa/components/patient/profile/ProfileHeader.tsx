import { t } from '@/lib/i18n/t';
import { profileHeaderClass, profileSubtitleClass, profileTitleClass } from './profileClasses';

export function ProfileHeader() {
  return (
    <header className={profileHeaderClass}>
      <div className="flex items-start gap-4 min-w-0 flex-1">
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h1 className={profileTitleClass} data-pt="page-title">
              {t('patient.profile_page.profile')}
            </h1>
          </div>
          <p className={profileSubtitleClass}>{t('patient.profile_page.manage_your_identity_contact_details_and_account_password')}</p>
        </div>
      </div>
    </header>
  );
}
