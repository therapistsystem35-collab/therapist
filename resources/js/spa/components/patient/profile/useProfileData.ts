import { useLayoutEffect, useEffect, useRef, useState, type FormEvent } from 'react';
import {
  usePatientProfile,
  useSavePatientProfile,
  useSetAppointmentReminders,
  useTransferPortalAccess,
  type PhoneTransfer,
  type ProfileForm,
} from '@/lib/api/patient/profile';
import { useQueryClient } from '@tanstack/react-query';
import { useBlocker } from 'react-router-dom';
import { usePerson } from '../PersonPicker';
import { canEndGuardianAccess } from './profileLogic';

/**
 * The identity side of the profile page: which identity is being edited (a guardian can switch), its form, the save, the
 * reminders switch and the phone-transfer confirmation. The form is loaded again whenever another identity is selected.
 */
export function useProfileData() {
  const { selected, choose } = usePerson();
  const client = useQueryClient();
  const [selectedId, setSelectedId] = useState<string | null>(selected?.patientId ?? null);
  const [pendingId, setPendingId] = useState<string | null>(null);
  const profileQuery = usePatientProfile(selectedId);
  const profile = profileQuery.data;
  const [edits, setEdits] = useState<Partial<ProfileForm>>({});
  const personKey = profile?.personKey ?? profile?.selectedUserId ?? '';
  const changed = Object.keys(edits).length > 0;
  const blocker = useBlocker(changed);
  const form = profile ? { ...profile.form, ...edits } : null;
  useEffect(() => {
    if (!changed) return;
    const warn = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = true;
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [changed]);
  const [transfer, setTransfer] = useState<PhoneTransfer | null>(null);
  const appliedSelection = useRef<string | null>(null);

  const saveProfile = useSavePatientProfile(selectedId);
  const saveReminders = useSetAppointmentReminders(selectedId);
  const confirmTransfer = useTransferPortalAccess();
  const resetProfileErrors = saveProfile.reset;

  useLayoutEffect(() => {
    if (!profile) {
      return;
    }
    const key = personKey;
    if (appliedSelection.current === key) {
      return;
    }
    appliedSelection.current = key;
    setEdits({});
    if (profile.personKey && profile.selectedPatientId) choose({ key: profile.personKey, patientId: profile.selectedPatientId });
    resetProfileErrors();
  }, [personKey, profile, resetProfileErrors, choose]);

  const patch = (partial: Partial<ProfileForm>) => {
    setEdits((current) => {
      const next = { ...current, ...partial };
      for (const key of Object.keys(next) as (keyof ProfileForm)[]) {
        if (next[key] === profile?.form[key]) delete next[key];
      }
      return next;
    });
  };

  const leave = () => {
    setEdits({});
    if (pendingId) {
      setSelectedId(pendingId);
      setPendingId(null);
    }
    if (blocker.state === 'blocked') blocker.proceed();
  };
  const stay = () => {
    setPendingId(null);
    if (blocker.state === 'blocked') blocker.reset();
  };
  const onSaveProfile = (event?: FormEvent, onSaved?: () => void) => {
    event?.preventDefault();
    const patientId = profile?.selectedPatientId;
    if (!form || !patientId) {
      return;
    }
    saveProfile.mutate(
      { patientId, form },
      {
        onSuccess: (result) => {
          setEdits({});
          void client.invalidateQueries({ queryKey: ['patient', 'home'] });
          void client.invalidateQueries({ queryKey: ['patient', 'booking'] });
          if (result.status === 'needs_phone_transfer' && result.phoneTransfer) {
            stay();
            setTransfer(result.phoneTransfer);
          } else {
            onSaved?.();
            leave();
          }
        },
        onError: stay,
      },
    );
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
    confirmTransfer.mutate(
      { patientId, phone: transfer.new },
      {
        onSuccess: () => {
          setTransfer(null);
          appliedSelection.current = null;
          choose(undefined);
          setEdits({});
          setSelectedId(null);
          client.removeQueries({ queryKey: ['patient'], type: 'inactive' });
          void client.invalidateQueries({ queryKey: ['patient'] });
        },
      },
    );
  };

  const endAccess = profile && form ? canEndGuardianAccess(profile.isGuardian, profile.guardianLink, form.phone) : false;

  return {
    profileQuery,
    profile,
    form,
    patch,
    setSelectedId: (id: string) => {
      if (saveProfile.isPending || confirmTransfer.isPending) return;
      if (changed) setPendingId(id);
      else setSelectedId(id);
    },
    confirmLeave: !!pendingId || blocker.state === 'blocked',
    stay,
    leave,
    changed,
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
