import { useMemo, useState } from 'react';
import { Button } from '@/components/common/Button';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { CoverImage } from '@/components/common/CoverImage';
import { ExerciseCoverPlaceholder } from '@/components/common/ExerciseCoverPlaceholder';
import { Icon, PlusIcon } from '@/components/common/icons';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { usePhysioExercises, type PhysioExerciseCard, type PhysioExerciseFilters } from '@/lib/api/physio/exercises';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { panelChoice, panelText } from './sessionFormat';

const BASE: PhysioExerciseFilters = { q: '', library_source: 'all', body_area: '', target_muscle: '', difficulty: '', active_status: 'active', sort: 'name' };

/** The body area and muscle under an exercise name (ExercisePickerFilterOptions::rowMeta). */
const metaOf = (row: PhysioExerciseCard): string => [row.body_area, row.target_munscle].filter((part) => part !== '').join(' · ');

function ExerciseOptionThumb({ row }: { row: PhysioExerciseCard }) {
  if (row.cover_url) {
    return <CoverImage src={row.cover_url} />;
  }

  return <ExerciseCoverPlaceholder />;
}

/**
 * The exercise field of the add and edit forms (the Filament exercise finder): the library's active exercises, searched by
 * name on the server, narrowed by body area and muscle ("Find by"). `valueLabel` names the chosen exercise while it is not in the list.
 */
export function ExercisePicker({
  id,
  value,
  valueLabel,
  onChange,
  filters = true,
  invalid = false,
  onCreate,
  createDisabled = false,
}: {
  id: string;
  value: string;
  valueLabel?: string;
  onChange: (exercise: { id: string; name: string; equipment: string }) => void;
  /** The body area and muscle selects above the search; the inline edit row leaves them out. */
  filters?: boolean;
  invalid?: boolean;
  /** "Create exercise" under the search and in the no-results state; the caller closes the picker and opens the create form. */
  onCreate?: () => void;
  createDisabled?: boolean;
}) {
  const [query, setQuery] = useState('');
  const [bodyArea, setBodyArea] = useState('');
  const [muscle, setMuscle] = useState('');
  const [q] = useDebouncedValue(query);
  const base = usePhysioExercises(BASE, filters);
  const list = usePhysioExercises({ ...BASE, q, body_area: bodyArea, target_muscle: muscle });
  const catalog = base.data?.pages[0]?.catalog;
  const grouped = base.data?.pages[0]?.filterOptions?.target_muscles_by_body_area?.[bodyArea];
  const muscles = useMemo(
    () => (bodyArea !== '' && grouped ? (catalog?.target_muscles ?? []).filter((option) => grouped.includes(option.value)) : (catalog?.target_muscles ?? [])),
    [catalog, bodyArea, grouped],
  );
  const rows = useMemo(() => {
    const seen = new Set<string>();
    return (list.data?.pages ?? []).flatMap((page) => page.data).filter((row) => !seen.has(row.id) && seen.add(row.id));
  }, [list.data]);
  const createButton = onCreate ? (
    <Button writes variant="tinted" size="record" icon={<Icon icon={PlusIcon} />} disabled={createDisabled} onClick={onCreate}>
      {panelText('create_exercise')}
    </Button>
  ) : undefined;
  const emptyText = bodyArea !== '' || muscle !== '' ? panelText('no_exercises_match_filters') : panelText('no_exercises_match_name');

  return (
    <div className="flex min-w-0 flex-col gap-2">
      {filters && catalog ? (
        <div className="grid grid-cols-1 gap-2 md:grid-cols-2">
          <Select aria-label={panelText('filter_body_area')} value={bodyArea} onChange={(event) => { setBodyArea(event.target.value); setMuscle(''); }}>
            <option value="">{panelText('any_body_area')}</option>
            {catalog.body_areas.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </Select>
          <Select aria-label={panelText('filter_muscle')} value={muscle} onChange={(event) => setMuscle(event.target.value)}>
            <option value="">{panelText('any_muscle')}</option>
            {muscles.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
          </Select>
        </div>
      ) : null}
      <Combobox
        id={id}
        options={rows}
        getKey={(row) => row.id}
        value={value}
        valueLabel={valueLabel}
        invalid={invalid}
        onChange={(row) => onChange({ id: row.id, name: row.name, equipment: row.equipment_needed ?? '' })}
        onQueryChange={setQuery}
        loading={list.isFetching}
        placeholder={panelText('select_exercise_placeholder')}
        searchPlaceholder={panelText('search_by_name')}
        emptyText={emptyText}
        emptyAction={createButton}
        renderValue={(row) => <Text as="span" truncate>{row.name}</Text>}
        renderOption={(row) => <ComboboxOption title={row.name} meta={metaOf(row)} leading={<ExerciseOptionThumb row={row} />} />}
      />
      {createButton ? <div className="flex">{createButton}</div> : null}
      {rows.length > 0 ? (
        <Text size="caption" tone="muted">
          {list.hasNextPage ? panelText('showing_first', { count: rows.length }) : panelChoice('exercise_count', rows.length)}
        </Text>
      ) : null}
    </div>
  );
}
