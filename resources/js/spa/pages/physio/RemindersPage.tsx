import { RemindersView } from '@/components/physio/reminders/RemindersView';

/**
 * The therapist's WhatsApp reminders (/physio-dashboard/reminders). The ported Filament markup and its data wiring live in
 * RemindersView (styles/reminders-skin.css); the page only mounts it.
 */
export function RemindersPage() {
  return <RemindersView />;
}
