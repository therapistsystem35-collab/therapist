import { Badge } from '@/components/common/Badge';
import { panelText } from './sessionFormat';

/** "Homework" (the patient sees it in the portal) or "In clinic" (the therapist's side only). */
export function HomeworkBadge({ homework }: { homework: boolean }) {
  return <Badge tone={homework ? 'primary' : 'neutral'}>{panelText(homework ? 'homework' : 'in_clinic')}</Badge>;
}
