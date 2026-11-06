import { t } from '@/lib/i18n/t';
/**
 * Shown when a form draft was restored. Nothing is rendered otherwise.
 */
export function DraftRestoredNote({
  restored,
  note,
  defaultMessage = t('kit.modal_draft_restored_note.restored_unsaved_changes'),
}: {
  restored: boolean;
  note?: string | null;
  defaultMessage?: string;
}) {
  if (!restored) {
    return null;
  }

  return (
    <p className="mx-6 mt-4 rounded-md border border-primary/20 bg-primary/10 px-3.5 py-2.5 text-sm font-medium text-primary" role="status">
      {note ? note : defaultMessage}
    </p>
  );
}
