import type { ExerciseOption } from '@/lib/api/shared/exercises';
import { t } from '@/lib/i18n/t';

const LEVELS = ['beginner', 'easy', 'intermediate', 'advanced', 'expert'];

/** A difficulty code ("beginner") as the physio panel's translated label; an unknown code keeps the label the server sent. */
export const levelLabel = (code: string | null | undefined, fallback: string): string => (code && LEVELS.includes(code) ? t(`physio.exercises.level_${code}`) : fallback);

/** The catalog's difficulty options with translated labels (physio only: the group is not loaded in the admin panel). */
export const levelOptions = (options: ExerciseOption[]): ExerciseOption[] => options.map((option) => ({ ...option, label: levelLabel(option.value, option.label) }));
