import { LogOutIcon } from '@/components/common/icons';
import { useShell } from '@/lib/api/shared/shell';
import { LogoutForm } from '@/shells/shared/LogoutForm';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { t } from '@/lib/i18n/t';
import { useEffect, useState } from 'react';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { BookingCodeCard } from './BookingCodeCard';
import { GuardianDangerZone } from './GuardianDangerZone';
import { IdentityCard } from './IdentityCard';
import { IdentitySelector } from './IdentitySelector';
import { PasswordCard } from './PasswordCard';
import { AppearanceCard, RemindersCard } from './PreferenceCards';
import { PhoneTransferModal } from './PhoneTransferModal';
import { ProfileHeader } from './ProfileHeader';
import { profilePageClass } from './profileClasses';
import { useProfileData } from './useProfileData';

export function ProfileScreen() {
  const data = useProfileData();
  const logout = useShell('patient').data?.urls.logout;
  const [identityOpen, setIdentityOpen] = useState(false);
  const { profile, form, profileQuery } = data;

  const errorKeys = Object.keys(data.errors).join(',');
  // New errors open the identity section (adjusted during render, not in an effect).
  const [seenErrorKeys, setSeenErrorKeys] = useState('');
  if (seenErrorKeys !== errorKeys) {
    setSeenErrorKeys(errorKeys);
    if (errorKeys) setIdentityOpen(true);
  }
  useEffect(() => {
    if (!errorKeys) return;
    const timer = window.setTimeout(() => document.querySelector<HTMLElement>('#patient-identity [aria-invalid=true]')?.focus(), 0);
    return () => window.clearTimeout(timer);
  }, [errorKeys]);

  if (profileQuery.isError && profileQuery.data === undefined) {
    return <ErrorState onRetry={() => void profileQuery.refetch()} retrying={profileQuery.isFetching} />;
  }

  const guardedName = profile?.guardedName ?? null;

  return (
    <>
      <div className={profilePageClass}>
        <ProfileHeader />
        {profileQuery.isPending && <PageSkeleton variant="form" />}
        {profile && form && (
          <>
            <IdentitySelector profile={profile} onSelect={data.setSelectedId} />
            <section aria-labelledby="profile-patient">
              <h2 id="profile-patient">{t('patient.settings.personal')}</h2>
              <div className="pt-settings">
                <IdentityCard
                  key={profile.personKey ?? profile.selectedUserId}
                  profile={profile}
                  form={form}
                  errors={data.errors}
                  saving={data.saving}
                  changed={data.changed}
                  open={identityOpen}
                  onToggle={() => setIdentityOpen((open) => !open)}
                  onPatch={data.patch}
                  onSubmit={(event) => data.onSaveProfile(event, () => setIdentityOpen(false))}
                />
                <RemindersCard
                  enabled={profile.remindersEnabled}
                  disabled={data.remindersPending || !profile.selectedPatientId}
                  onToggle={data.onToggleReminders}
                />
              </div>
            </section>

            <section aria-labelledby="profile-account">
              <h2 id="profile-account">
                {t('patient.settings.account')}
                {profile.isGuardian && profile.ownerName && (
                  <>
                    {' '}
                    · <bdi>{profile.ownerName}</bdi>
                  </>
                )}
              </h2>
              <div className="pt-settings">
                {profile.isGuardian ? (
                  <p className="pt-setting">
                    <small className="col-span-full mt-0">{t('patient.profile_page.dependent_books_with_your_code', { name: guardedName ?? '' })}</small>
                  </p>
                ) : (
                  profile.bookingCode && (
                    <BookingCodeCard key={profile.personKey ?? profile.selectedUserId} code={profile.bookingCode} support={profile.support} />
                  )
                )}
                <AppearanceCard />
                {profile.showPassword && <PasswordCard />}
              </div>
            </section>
            {profile.isGuardian && profile.guardianLink && (
              <GuardianDangerZone
                guardedName={guardedName}
                canEnd={data.endAccess}
                onEnd={() => {
                  if (data.endAccess) data.setTransfer({ old: profile.actorPhone, new: form.phone.trim() });
                }}
              />
            )}
            {logout && (
              <LogoutForm action={logout}>
                <button type="submit" className="pt-profile-logout">
                  <LogOutIcon size={20} aria-hidden="true" />
                  {t('patient.shell.sign_out')}
                </button>
              </LogoutForm>
            )}
          </>
        )}
      </div>

      <ConfirmModal
        open={data.confirmLeave}
        onClose={data.stay}
        onConfirm={data.leave}
        variant="danger"
        title={t('patient.mobile.draft')}
        confirmLabel={t('patient.mobile.discard')}
        cancelLabel={t('kit.keep_editing')}
        locked={data.saving}
        confirmDisabled={data.saving}
      >
        <button className="pt-action" onClick={() => data.onSaveProfile()} disabled={data.saving} type="button">
          {t('patient.mobile.save')}
        </button>
      </ConfirmModal>
      <PhoneTransferModal
        open={data.transfer !== null}
        busy={data.transferring}
        newPhone={data.transfer?.new ?? ''}
        oldPhone={data.transfer?.old ?? ''}
        onClose={() => data.setTransfer(null)}
        onConfirm={data.onConfirmTransfer}
      />
    </>
  );
}
