import { cn } from '../../lib/cn';

/**
 * DraftRestoredNote — React port of resources/views/components/modal-draft-restored.blade.php.
 * Rendered only when a draft was actually restored (Blade uses x-if, so nothing is in the DOM otherwise).
 *
 *   p.tm-modal-draft-restored role=status  — text = note || defaultMessage
 */
export interface DraftRestoredNoteProps {
  restored: boolean;
  note?: string | null;
  defaultMessage?: string;
  className?: string;
}

export function DraftRestoredNote({
  restored,
  note,
  defaultMessage = 'Restored unsaved changes',
  className,
}: DraftRestoredNoteProps) {
  if (!restored) {
    return null;
  }

  return (
    <p className={cn('tm-modal-draft-restored', className)} role="status">
      {note ? note : defaultMessage}
    </p>
  );
}
