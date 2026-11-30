import { useState } from 'react';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { GuardianBanner } from './GuardianBanner';
import { GuardianDangerZone } from './GuardianDangerZone';
import { IdentityCard } from './IdentityCard';
import { IdentitySelector } from './IdentitySelector';
import { PasswordCard } from './PasswordCard';
import { AppearanceCard, RemindersCard } from './PreferenceCards';
import { PhoneTransferModal } from './PhoneTransferModal';
import { ProfileHeader } from './ProfileHeader';
import { profilePageClass } from './profileClasses';
import { useProfileData } from './useProfileData';
import { usePasswordForm } from './usePasswordForm';

/**
 * Patient profile, at production parity with the Filament page (Patient/Pages/Profile.php, profile.blade.php). The markup
 * follows the production blade; each part is its own component in this folder and the two forms' state is in
 * useProfileData and usePasswordForm.
 */
export function ProfileScreen() {
  const data = useProfileData();
  const password = usePasswordForm();
  const [identityOpen, setIdentityOpen] = useState(true);
  const { profile, form, profileQuery } = data;

  if (profileQuery.isError && profileQuery.data === undefined) {
    return <ErrorState onRetry={() => void profileQuery.refetch()} retrying={profileQuery.isFetching} />;
  }

  const guardedName = profile?.guardedName ?? null;

  return (
    <>
      {profile?.isGuardian && guardedName ? <GuardianBanner guardedName={guardedName} /> : null}

      <div className={profilePageClass}>
        <ProfileHeader />

        {profile && profile.identities.length > 1 ? <IdentitySelector profile={profile} onSelect={data.setSelectedId} /> : null}

        {profileQuery.isPending ? <PageSkeleton variant="form" /> : null}

        {form && profile ? (
          <div className="flex flex-col gap-5 w-full">
            <IdentityCard
              profile={profile}
              form={form}
              errors={data.errors}
              saving={data.saving}
              open={identityOpen}
              onToggle={() => setIdentityOpen((open) => !open)}
              onPatch={data.patch}
              onSubmit={data.onSaveProfile}
            />
            {profile.showPassword ? <PasswordCard form={password} /> : null}
          </div>
        ) : null}

        <RemindersCard
          enabled={profile?.remindersEnabled ?? true}
          disabled={data.remindersPending || !profile?.selectedPatientId}
          onToggle={data.onToggleReminders}
        />
        <AppearanceCard />

        {profile?.isGuardian && profile.guardianLink ? (
          <GuardianDangerZone
            guardedName={guardedName}
            canEnd={data.endAccess}
            onEnd={() => {
              if (form && data.endAccess) {
                data.setTransfer({ old: profile.actorPhone, new: form.phone.trim() });
              }
            }}
          />
        ) : null}
      </div>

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
