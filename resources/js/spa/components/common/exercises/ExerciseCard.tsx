import { useNavigate } from 'react-router-dom';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { Checkbox } from '@/components/common/Checkbox';
import { ExerciseCoverPlaceholder } from '@/components/common/ExerciseCoverPlaceholder';
import { HoverPlayCover } from '@/components/common/HoverPlayCover';
import { BanIcon, CircleCheckIcon, EyeIcon, Icon, PinIcon, PinSolidIcon, SquarePenIcon } from '@/components/common/icons';
import { MediaCard } from '@/components/common/MediaCard';
import { Tooltip } from '@/components/common/Tooltip';
import type { PhysioExerciseCard } from '@/lib/api/physio/exercises';
import type { ExerciseOption } from '@/lib/api/shared/exercises';
import { t } from '@/lib/i18n/t';
import { levelLabel } from './levelText';

/** What the card and table row actions need from the page. */
export type ExerciseActionHandlers = {
  pinsAtLimit: boolean;
  /** The id whose pin request is running. */
  pinningId: string | null;
  loadingEditId: string | null;
  toggleBusy: boolean;
  onEdit: (id: string) => void;
  onPin: (row: PhysioExerciseCard) => void;
  onToggleActive: (row: PhysioExerciseCard) => void;
};

export type ExerciseChoices = { target_muscles: ExerciseOption[]; body_areas: ExerciseOption[]; difficulties: ExerciseOption[] };

const DIFFICULTY_RANK: Record<string, number> = { beginner: 1, easy: 2, intermediate: 3, advanced: 4, expert: 5 };

export const labelOf = (options: ExerciseOption[], value: string): string => options.find((option) => option.value === value)?.label || value;

const detailsUrl = (id: string): string => `/physio-dashboard/exercises/details?exercise=${encodeURIComponent(id)}`;

/** Five dots, as many lit as the difficulty ranks (an unknown level lights none). Decorative: the label beside them says it. */
function DifficultyDots({ level }: { level: string }) {
  const rank = DIFFICULTY_RANK[level] ?? 0;
  return (
    <span aria-hidden="true" className="inline-flex items-center gap-1">
      {[1, 2, 3, 4, 5].map((dot) => (
        <span key={dot} className={`size-[7px] rounded-full ${dot <= rank ? 'bg-primary' : 'bg-border'}`} />
      ))}
    </span>
  );
}

/** The corner pin of a card, or a row action of the table. Only the therapist's own exercises can be pinned. */
function PinButton({ row, handlers }: { row: PhysioExerciseCard; handlers: ExerciseActionHandlers }) {
  const atLimit = !row.is_pinned && handlers.pinsAtLimit;
  const label = row.is_pinned
    ? t('physio.exercises.unpin_exercise')
    : atLimit
      ? t('physio.exercises.maximum_15_pinned_exercises')
      : t('physio.exercises.pin_exercise');
  const name = `${label}: ${row.name}`;

  return (
    <Tooltip label={label}>
      <Button writes
        variant="ghost"
        size="record"
        iconOnly
        disabled={handlers.pinningId === row.id || atLimit}
        aria-label={name}
        aria-pressed={row.is_pinned}
        icon={<Icon icon={row.is_pinned ? PinSolidIcon : PinIcon} />}
        onClick={() => handlers.onPin(row)}
      >
        {name}
      </Button>
    </Tooltip>
  );
}

/**
 * View, Edit (own exercises) and Activate or Deactivate. On a card the last one is a labelled button; in the
 * table it is an icon, and the pin joins the row.
 */
export function ExerciseActions({ row, handlers, layout }: { row: PhysioExerciseCard; handlers: ExerciseActionHandlers; layout: 'card' | 'table' }) {
  const viewLabel = t('physio.exercises.view');
  const editLabel = t('physio.exercises.edit');
  const toggleLabel = row.is_active ? t('physio.exercises.deactivate') : t('physio.exercises.activate');
  const toggleName = `${toggleLabel} ${row.name}`;
  const toggleTitle = row.is_default
    ? (row.is_active ? t('physio.exercises.hide_default_title') : t('physio.exercises.show_default_title'))
    : (row.is_active ? t('physio.exercises.mark_inactive_title') : t('physio.exercises.mark_active_title'));

  return (
    <>
      <Tooltip label={viewLabel}>
        <ButtonLink to={detailsUrl(row.id)} variant="ghost" size="record" iconOnly icon={<Icon icon={EyeIcon} />}>
          {`${viewLabel} ${row.name}`}
        </ButtonLink>
      </Tooltip>
      {row.can_edit ? (
        <Tooltip label={editLabel}>
          <Button writes
            variant="ghost"
            size="record"
            iconOnly
            busy={handlers.loadingEditId === row.id}
            aria-label={`${editLabel} ${row.name}`}
            icon={<Icon icon={SquarePenIcon} />}
            onClick={() => handlers.onEdit(row.id)}
          >
            {`${editLabel} ${row.name}`}
          </Button>
        </Tooltip>
      ) : null}
      {layout === 'table' && row.can_pin ? <PinButton row={row} handlers={handlers} /> : null}
      {row.can_toggle_active && layout === 'card' ? (
        <Button writes variant="outlined" size="record" disabled={handlers.toggleBusy} title={toggleTitle} aria-label={toggleName} onClick={() => handlers.onToggleActive(row)}>
          {toggleLabel}
        </Button>
      ) : null}
      {row.can_toggle_active && layout === 'table' ? (
        <Tooltip label={toggleLabel}>
          <Button writes
            variant="ghost"
            size="record"
            iconOnly
            disabled={handlers.toggleBusy}
            title={toggleTitle}
            aria-label={toggleName}
            icon={<Icon icon={row.is_active ? BanIcon : CircleCheckIcon} />}
            onClick={() => handlers.onToggleActive(row)}
          >
            {toggleName}
          </Button>
        </Tooltip>
      ) : null}
    </>
  );
}

/** One exercise of the grid: target muscle · body area, the difficulty dots and label, the pin in the corner, the actions below. */
export function ExerciseCard({
  row,
  choices,
  handlers,
  selecting,
  selected,
  onSelect,
}: {
  row: PhysioExerciseCard;
  choices: ExerciseChoices;
  handlers: ExerciseActionHandlers;
  /** Select mode: show the checkbox, hide the actions. */
  selecting: boolean;
  selected: boolean;
  onSelect: (id: string) => void;
}) {
  const navigate = useNavigate();
  const classification = [
    row.target_munscle ? labelOf(choices.target_muscles, row.target_munscle) : null,
    row.body_area ? labelOf(choices.body_areas, row.body_area) : null,
  ].filter(Boolean).join(' · ');
  const pickable = selecting && row.can_toggle_active;

  return (
    <MediaCard
      size="sm"
      fill
      clampTitle
      muted={!row.is_active}
      title={row.name}
      selected={pickable && selected}
      onClick={pickable ? () => onSelect(row.id) : selecting ? undefined : () => navigate(detailsUrl(row.id))}
      image={row.cover_url ? <HoverPlayCover key={row.cover_url} src={row.cover_url} /> : <ExerciseCoverPlaceholder />}
      overlay={pickable ? <Checkbox checked={selected} aria-label={t('physio.exercises.select_name', { name: row.name })} onCheckedChange={() => onSelect(row.id)} /> : undefined}
      overlayEnd={row.can_pin ? <PinButton row={row} handlers={handlers} /> : undefined}
      badges={(
        <>
          <Badge tone={row.is_default ? 'neutral' : 'success'}>{row.is_default ? t('physio.exercises.library') : t('physio.exercises.mine')}</Badge>
          {!row.is_active ? <Badge tone="warning">{t('physio.exercises.inactive')}</Badge> : null}
        </>
      )}
      meta={(
        <span className="flex flex-col gap-1">
          {classification}
          {row.difficulety_klevel ? (
            <span className="inline-flex items-center gap-1.5">
              <DifficultyDots level={row.difficulety_klevel} />
              {levelLabel(row.difficulety_klevel, labelOf(choices.difficulties, row.difficulety_klevel))}
            </span>
          ) : null}
        </span>
      )}
      actions={selecting ? undefined : <ExerciseActions row={row} handlers={handlers} layout="card" />}
    />
  );
}
