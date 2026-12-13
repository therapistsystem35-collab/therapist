import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import type { ExerciseVisibilityChange } from '@/lib/api/physio/exercises';
import { t } from '@/lib/i18n/t';

/** Counts what activating or deactivating every exercise matching the filters would change, and asks before doing it. */
export function ExerciseBulkModal({
  isActive,
  preview,
  counting,
  applying,
  onClose,
  onConfirm,
}: {
  /** The change being confirmed; null keeps the modal closed. */
  isActive: boolean | null;
  preview: ExerciseVisibilityChange | undefined;
  counting: boolean;
  applying: boolean;
  onClose: () => void;
  onConfirm: () => void;
}) {
  const activate = isActive === true;

  return (
    <ConfirmModal writes
      title={t(activate ? 'physio.exercise_visibility.activate_title' : 'physio.exercise_visibility.deactivate_title')}
      dialogId="library-bulk-confirm"
      open={isActive !== null}
      locked={applying}
      onClose={onClose}
      onConfirm={onConfirm}
      confirmLabel={t(activate ? 'physio.exercise_visibility.activate' : 'physio.exercise_visibility.deactivate')}
      busy={applying}
      busyLabel={t(activate ? 'physio.exercise_visibility.activating' : 'physio.exercise_visibility.deactivating')}
      confirmDisabled={counting || !preview || preview.total === 0}
      variant={activate ? 'confirm' : 'danger'}
    >
      {counting || !preview ? <p>{t('physio.exercise_visibility.counting')}</p> : null}
      {!counting && preview?.total === 0 ? <p>{t(activate ? 'physio.exercise_visibility.nothing_active' : 'physio.exercise_visibility.nothing_inactive')}</p> : null}
      {!counting && preview && preview.total > 0 ? (
        <div className="flex flex-col gap-2">
          <p>{t(activate ? 'physio.exercise_visibility.activates' : 'physio.exercise_visibility.deactivates', { count: preview.total })}</p>
          <p>{t('physio.exercise_visibility.default_count', { count: preview.default_count })}</p>
          <p>{t('physio.exercise_visibility.custom_count', { count: preview.custom_count })}</p>
          {preview.library_mode_changed ? <p>{t(activate ? 'physio.exercise_visibility.library_on' : 'physio.exercise_visibility.library_off')}</p> : null}
          {!activate ? <p>{t('physio.exercise_visibility.keep_note')}</p> : null}
        </div>
      ) : null}
    </ConfirmModal>
  );
}
