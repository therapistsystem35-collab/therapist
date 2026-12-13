import { useState } from 'react';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Text } from '@/components/common/Text';
import { useDeleteSession } from '@/lib/api/physio/caseSession';
import { DELETE_WORD, panelText } from './sessionFormat';

/** Delete session (Filament case-session-panel.blade.php): the word DELETE has to be typed first. */
export function DeleteSessionModal({
  patientId,
  caseId,
  sessionId,
  open,
  onClose,
  onDeleted,
}: {
  patientId: string;
  caseId: string;
  sessionId: string;
  open: boolean;
  onClose: () => void;
  onDeleted: () => void;
}) {
  const remove = useDeleteSession(patientId, caseId, sessionId);
  const [typed, setTyped] = useState('');
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    setTyped('');
  }

  return (
    <ConfirmModal writes
      title={panelText('delete_title')}
      subtitle={panelText('delete_subtitle')}
      dialogId="delete-session"
      variant="alert"
      open={open}
      locked={remove.isPending}
      busy={remove.isPending}
      onClose={() => { remove.reset(); onClose(); }}
      confirmLabel={panelText('delete_title')}
      busyLabel={panelText('deleting')}
      confirmDisabled={typed !== DELETE_WORD}
      onConfirm={() => remove.mutate(typed, { onSuccess: () => { onClose(); onDeleted(); } })}
    >
      <Text>{panelText('delete_body')}</Text>
      <Field id="delete-session-confirm-input" label={panelText('delete_confirmation')} error={remove.fieldErrors.confirm}>
        <Input autoComplete="off" placeholder={panelText('delete_placeholder')} value={typed} onChange={(event) => setTyped(event.target.value)} />
      </Field>
    </ConfirmModal>
  );
}
