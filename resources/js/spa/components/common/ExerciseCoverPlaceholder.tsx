import { Icon, ImageIcon } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';

const SRC = '/Images/exercise-cover-placeholder.jpg';

/** Exercise-themed placeholder art when an exercise has no cover image. */
export function ExerciseCoverPlaceholder() {
  return (
    <img
      src={SRC}
      alt={t('portal.pages_shared_exercises_exercise_cover.no_cover_image')}
      loading="lazy"
      decoding="async"
      className="h-full w-full object-cover"
    />
  );
}

/** An exercise with no cover in a list card: a neutral tile with a label, so it never reads as a real photo. */
export function NoImageTile({ label }: { label: string }) {
  return (
    <div className="flex h-full w-full flex-col items-center justify-center gap-1 bg-muted text-muted-foreground">
      <Icon icon={ImageIcon} />
      <span className="text-xs">{label}</span>
    </div>
  );
}
