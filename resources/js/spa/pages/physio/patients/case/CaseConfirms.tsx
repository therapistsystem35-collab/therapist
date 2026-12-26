import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

/** "Delete Case": the typed DELETE confirmation (Filament delete-case-confirm-modal). */
export function CaseConfirms({ open, onClose, deleteText, onDeleteText, deleting, onDeleteCase }: {
  open: boolean;
  onClose: () => void;
  deleteText: string;
  onDeleteText: (value: string) => void;
  deleting: boolean;
  onDeleteCase: () => void;
}) {
  const [before, after] = text('delete_case_body', { word: '\u0000' }).split('\u0000');

  return (
    <ConfirmModal writes
      title={text('delete_case')}
      subtitle={text('delete_case_subtitle')}
      open={open}
      dialogId="delete-case"
      locked={deleting}
      busy={deleting}
      busyLabel={text('deleting')}
      onClose={onClose}
      onConfirm={onDeleteCase}
      confirmLabel={text('delete_case')}
      confirmDisabled={deleteText !== 'DELETE' || deleting}
      variant="alert"
    >
      <Text>
        {before}
        <strong>{text('delete_word')}</strong>
        {after ?? ''}
      </Text>
      <Field id="delete-case-confirm-input" label={text('confirmation')}>
        <Input autoComplete="off" placeholder={text('type_delete_here')} value={deleteText} onChange={(event) => onDeleteText(event.target.value)} />
      </Field>
    </ConfirmModal>
  );
}
