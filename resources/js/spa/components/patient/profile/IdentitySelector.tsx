import { ChevronsUpDownIcon, UserRoundIcon } from '@/components/common/icons';
import type { PatientProfile } from '@/lib/api/patient/profile';
import { t } from '@/lib/i18n/t';
import { GuardianBanner } from './GuardianBanner';

/** Let the phone present its own picker. Only the server's current selection is shown until a switch succeeds. */
export function IdentitySelector({ profile, onSelect }: { profile: PatientProfile; onSelect: (patientId: string) => void }) {
  const active = profile.identities.find(
    (identity) =>
      identity.selected ??
      (profile.personKey && identity.personKey
        ? profile.personKey === identity.personKey
        : identity.patientId === profile.selectedPatientId || identity.userId === profile.selectedUserId),
  );
  const name = active?.name || [profile.form.firstName, profile.form.lastName].filter(Boolean).join(' ') || t('patient.profile_page.patient');
  const initials = active?.initials || profile.form.firstName.slice(0, 1) + profile.form.lastName.slice(0, 1);
  return (
    <div className="pt-person pt-profile-person" data-pt="identity-selector">
      <span className="pt-profile-initials" aria-hidden="true">
        {initials || <UserRoundIcon />}
      </span>
      <span>
        <strong>
          <bdi>{name}</bdi>
        </strong>
        {profile.isGuardian && profile.guardedName ? (
          <GuardianBanner guardedName={profile.guardedName} />
        ) : (
          <small>{t(profile.isGuardian ? 'patient.profile_page.managed_profile' : 'patient.mobile.self')}</small>
        )}
      </span>
      {profile.identities.length > 1 && (
        <>
          <span className="pt-profile-switch">
            {t('patient.settings.switch')} <ChevronsUpDownIcon size={17} aria-hidden="true" />
          </span>
          <select aria-label={t('patient.mobile.people')} value={active?.patientId ?? ''} onChange={(e) => onSelect(e.target.value)}>
            {!active && (
              <option disabled value="">
                {name}
              </option>
            )}
            {profile.identities.map((identity) => (
              <option key={identity.personKey ?? identity.patientId} value={identity.patientId}>
                {identity.name ?? t('patient.profile_page.patient')} ·{' '}
                {t(identity.isSelf ? 'patient.mobile.self' : 'patient.profile_page.managed_profile')}
              </option>
            ))}
          </select>
        </>
      )}
    </div>
  );
}
