import { CheckGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import type { PatientProfile } from '@/lib/api/patient/profile';
import { t } from '@/lib/i18n/t';
import {
  selectorAvatarClass,
  selectorBodyClass,
  selectorCardClassFor,
  selectorCheckClass,
  selectorGridClass,
  selectorLabelClass,
  selectorMetaClass,
  selectorNameClass,
  selectorSectionClass,
} from './profileGuardianClasses';

/** "Whose profile are you editing?": a card per identity the signed-in account can manage (shown for two or more). */
export function IdentitySelector({ profile, onSelect }: { profile: PatientProfile; onSelect: (patientId: string) => void }) {
  return (
    <div className={selectorSectionClass} data-pt="identity-selector">
      <p className={selectorLabelClass}>{t('patient.profile_page.whose_profile_are_you_editing')}</p>
      <div className={selectorGridClass}>
        {profile.identities.map((identity) => {
          const active = identity.patientId === profile.selectedPatientId || identity.userId === profile.selectedUserId;
          return (
            <button key={identity.patientId} type="button" className={selectorCardClassFor(active)} aria-pressed={active} onClick={() => onSelect(identity.patientId)}>
              <span className={selectorAvatarClass} aria-hidden="true">
                {identity.initials || '?'}
              </span>
              <span className={selectorBodyClass}>
                <span className={selectorNameClass} dir="auto">
                  {identity.name ?? t('patient.profile_page.patient')}
                </span>
                <span className={selectorMetaClass}>{identity.isSelf ? t('patient.profile_page.your_account') : t('patient.profile_page.managed_profile')}</span>
              </span>
              {active ? <span className={selectorCheckClass}><CheckGlyph /></span> : null}
            </button>
          );
        })}
      </div>
    </div>
  );
}
