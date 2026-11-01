/**
 * Shown when a form draft was restored. Nothing is rendered otherwise.
 */
export function DraftRestoredNote({
  restored,
  note,
  defaultMessage = 'Restored unsaved changes',
}: {
  restored: boolean;
  note?: string | null;
  defaultMessage?: string;
}) {
  if (!restored) {
    return null;
  }

  return (
    <p className="mx-6 mt-4 rounded-control border border-primary/20 bg-primary/10 px-3.5 py-2.5 text-sm font-medium text-primary" role="status">
      {note ? note : defaultMessage}
    </p>
  );
}
