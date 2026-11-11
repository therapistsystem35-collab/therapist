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
