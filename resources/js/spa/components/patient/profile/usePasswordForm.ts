import { useState, type FormEvent } from 'react';
import { useChangeMyPassword } from '@/lib/api/patient/profile';

/** The change-password card: its three fields, the save, and the field errors from a 422. The fields clear after a save. */
export function usePasswordForm() {
  const [open, setOpen] = useState(false);
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [confirm, setConfirm] = useState('');
  const save = useChangeMyPassword();

  const submit = (event: FormEvent) => {
    event.preventDefault();
    save.mutate(
      { current_password: current, password: next, password_confirmation: confirm },
      {
        onSuccess: () => {
          setCurrent('');
          setNext('');
          setConfirm('');
          setOpen(false);
        },
      },
    );
  };

  return {
    open,
    toggle: () => setOpen((value) => !value),
    current,
    setCurrent,
    next,
    setNext,
    confirm,
    setConfirm,
    errors: save.fieldErrors,
    pending: save.isPending,
    submit,
  };
}
