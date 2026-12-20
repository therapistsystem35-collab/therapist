import { t } from '@/lib/i18n/t';
import { dangerDescClass, dangerHintClass, dangerTitleClass, dangerZoneClass, profileDangerButtonClass } from './profileGuardianClasses';
import { mark } from './profileLogic';
import { withNodes } from './withNodes';

/** "End my access to this profile": a guardian hands the portal login over to the patient's own number. */
export function GuardianDangerZone({ guardedName, canEnd, onEnd }: { guardedName: string | null; canEnd: boolean; onEnd: () => void }) {
  return (
    <div className={dangerZoneClass} data-pt="danger-zone">
      <h3 className={dangerTitleClass}>{t('patient.profile_page.guardian_access')}</h3>
      <p className={dangerDescClass}>
        {guardedName
          ? withNodes(t('patient.profile_page.to_end_your_access_to_value_s_account', { value: mark('name') }), { name: <bdi dir="auto">{guardedName}</bdi> })
          : t('patient.profile_page.to_end_your_access_to_this_profile_s_account')}
      </p>
      {!canEnd ? <p className={dangerHintClass}>{t('patient.profile_page.add_a_complete_patient_phone_number_e_g')}</p> : null}
      <button type="button" className={profileDangerButtonClass} disabled={!canEnd} onClick={onEnd}>
        {t('patient.profile_page.end_my_access_to_this_profile')}
      </button>
    </div>
  );
}
