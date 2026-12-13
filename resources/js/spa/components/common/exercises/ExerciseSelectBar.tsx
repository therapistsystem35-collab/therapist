import { Button } from '@/components/common/Button';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';

/**
 * The bar of select mode. It is the last thing in the list and sticks to the bottom of the scrolling shell, so it stays in
 * view while exercises are picked anywhere in the list: 16px above the shell body's bottom edge; below md the body's pb-16 already clears the mobile bottom nav.
 * At the end of the list it rests in the flow, below the last row.
 */
export function ExerciseSelectBar({
  count,
  canActivate,
  canDeactivate,
  showActivateAll,
  busy,
  onActivate,
  onDeactivate,
  onDeactivateAll,
  onActivateAll,
  onCancel,
}: {
  count: number;
  /** Some selected exercise is inactive. */
  canActivate: boolean;
  /** Some selected exercise is active. */
  canDeactivate: boolean;
  showActivateAll: boolean;
  busy: boolean;
  onActivate: () => void;
  onDeactivate: () => void;
  onDeactivateAll: () => void;
  onActivateAll: () => void;
  onCancel: () => void;
}) {
  return (
    <div
      role="toolbar"
      aria-label={t('physio.exercises.selected_exercises')}
      className="sticky bottom-4 z-20 flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card p-3 shadow-card"
    >
      <Text tone="muted">{t('physio.exercises.n_selected', { count })}</Text>
      {canActivate ? <Button writes variant="secondary" touch disabled={busy} onClick={onActivate}>{t('physio.exercises.activate')}</Button> : null}
      {canDeactivate ? <Button writes variant="danger" touch disabled={busy} onClick={onDeactivate}>{t('physio.exercises.deactivate')}</Button> : null}
      <Button writes variant="danger" touch onClick={onDeactivateAll}>{t('physio.exercise_visibility.deactivate_all')}</Button>
      {showActivateAll ? <Button writes variant="secondary" touch onClick={onActivateAll}>{t('physio.exercise_visibility.activate_all')}</Button> : null}
      <Button variant="ghost" touch onClick={onCancel}>{t('kit.cancel')}</Button>
    </div>
  );
}
