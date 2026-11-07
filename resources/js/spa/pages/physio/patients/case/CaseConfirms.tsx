import { Input } from '@/components/common/Input';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { t, tChoice } from '@/lib/i18n/t';

export type CaseConfirm = 'delete' | 'delete-session' | 'program-pdf' | null;

/** Delete the case or the session (both need DELETE typed exactly), and the program PDF warning. */
export function CaseConfirms({ confirm, onClose, deleteText, onDeleteText, deleting, onDeleteCase, onDeleteSession, programExporting, onProgramPdf, exercisesWithoutDose }: {
  confirm: CaseConfirm;
  onClose: () => void;
  deleteText: string;
  onDeleteText: (value: string) => void;
  deleting: boolean;
  onDeleteCase: () => void;
  onDeleteSession: () => void;
  programExporting: boolean;
  onProgramPdf: () => void;
  exercisesWithoutDose: number;
}) {
  return (
    <>
      <ConfirmModal
        title={t('physio.patients_case_detail_page.delete_case_2')}
        open={confirm === 'delete'}
        dialogId="delete-case"
        locked={deleting}
        busy={deleting}
        busyLabel={t('physio.patients_case_detail_page.deleting')}
        onClose={onClose}
        onConfirm={onDeleteCase}
        confirmDisabled={deleteText !== 'DELETE' || deleting}
        variant="danger"
      >
        <p>{t('physio.patients_case_detail_page.type_delete_to_remove_this_case')}</p>
        <Input aria-label={t('physio.patients_case_detail_page.type_delete')} placeholder={t('physio.patients_case_detail_page.delete_word')} value={deleteText} onChange={(event) => onDeleteText(event.target.value)} />
      </ConfirmModal>
      <ConfirmModal
        title={t('physio.patients_case_detail_page.delete_session_2')}
        open={confirm === 'delete-session'}
        dialogId="delete-session"
        locked={deleting}
        busy={deleting}
        busyLabel={t('physio.patients_case_detail_page.deleting')}
        onClose={onClose}
        onConfirm={onDeleteSession}
        confirmDisabled={deleteText !== 'DELETE' || deleting}
        variant="danger"
      >
        <p>{t('physio.patients_case_detail_page.type_delete_to_remove_this_session')}</p>
        <Input aria-label={t('physio.patients_case_detail_page.type_delete')} placeholder={t('physio.patients_case_detail_page.delete_word')} value={deleteText} onChange={(event) => onDeleteText(event.target.value)} />
      </ConfirmModal>

      <ConfirmModal
        title={t('physio.case_export.program_title')}
        dialogId="program-pdf-confirm"
        open={confirm === 'program-pdf'}
        locked={programExporting}
        onClose={onClose}
        onConfirm={onProgramPdf}
        confirmLabel={t('physio.case_export.download')}
        busy={programExporting}
        busyLabel={t('physio.case_export.queuing')}
      >
        <p>{tChoice('physio.case_export.program_body', exercisesWithoutDose, { count: exercisesWithoutDose })}</p>
      </ConfirmModal>
    </>
  );
}
