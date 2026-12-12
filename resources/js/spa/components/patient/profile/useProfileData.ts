import { useEffect, useRef, useState, type FormEvent } from 'react';
import {
  usePatientProfile,
  useSavePatientProfile,
  useSetAppointmentReminders,
  useTransferPortalAccess,
  type PhoneTransfer,
  type ProfileForm,
} from '@/lib/api/patient/profile';
import { canEndGuardianAccess } from './profileLogic';

/**
 * The identity side of the profile page: which identity is being edited (a guardian can switch), its form, the save, the
 * reminders switch and the phone-transfer confirmation. The form is loaded again whenever another identity is selected.
 */
export function useProfileData() {
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const profileQuery = usePatientProfile(selectedId);
  const profile = profileQuery.data;
  const [form, setForm] = useState<ProfileForm | null>(null);
  const [transfer, setTransfer] = useState<PhoneTransfer | null>(null);
  const appliedSelection = useRef<string | null>(null);

  const saveProfile = useSavePatientProfile(selectedId);
  const saveReminders = useSetAppointmentReminders(selectedId);
  const confirmTransfer = useTransferPortalAccess();
  const resetProfileErrors = saveProfile.reset;

  useEffect(() => {
    if (!profile) {
      return;
    }
    const key = profile.selectedPatientId ?? '';
    if (appliedSelection.current === key) {
      return;
    }
    appliedSelection.current = key;
    setForm(profile.form);
    resetProfileErrors();
  }, [profile, resetProfileErrors]);

  const patch = (partial: Partial<ProfileForm>) => {
    setForm((current) => (current ? { ...current, ...partial } : current));
  };

  const onSaveProfile = (event: FormEvent) => {
    event.preventDefault();
    const patientId = profile?.selectedPatientId;
    if (!form || !patientId) {
      return;
    }
    saveProfile.mutate({ patientId, form }, {
      onSuccess: (result) => {
        setForm(result.data.form);
        if (result.status === 'needs_phone_transfer' && result.phoneTransfer) {
          setTransfer(result.phoneTransfer);
        }
      },
    });
  };

  const onToggleReminders = (enabled: boolean) => {
    const patientId = profile?.selectedPatientId;
    if (patientId) {
      saveReminders.mutate({ patientId, enabled });
    }
  };

  const onConfirmTransfer = () => {
    const patientId = profile?.selectedPatientId;
    if (!patientId || !transfer) {
      return;
    }
    confirmTransfer.mutate({ patientId, phone: transfer.new }, {
      onSuccess: () => {
        setTransfer(null);
        appliedSelection.current = null;
        setSelectedId(null);
      },
    });
  };

  const endAccess = profile && form ? canEndGuardianAccess(profile.isGuardian, profile.guardianLink, form.phone) : false;

  return {
    profileQuery,
    profile,
    form,
    patch,
    setSelectedId,
    errors: saveProfile.fieldErrors,
    saving: saveProfile.isPending,
    onSaveProfile,
    remindersPending: saveReminders.isPending,
    onToggleReminders,
    transfer,
    setTransfer,
    transferring: confirmTransfer.isPending,
    onConfirmTransfer,
    endAccess,
  };
}

export type ProfileData = ReturnType<typeof useProfileData>;
