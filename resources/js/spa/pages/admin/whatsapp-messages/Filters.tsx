import { useEffect, useRef, useState } from 'react';
import { ChevronDownIcon, SearchIcon, XIcon } from '@/components/common/icons';
import type { Option } from '@/lib/api/types';
import { optionLabel, SOURCE_OPTIONS, STATUS_OPTIONS, TYPE_OPTIONS } from '../whatsappMessageDisplay';

const ROOT = 'whatsapp-reminders-page';

export type FilterValues = { search: string; status: string; therapist: string; type: string; reason: string; source: string };
export type FilterKey = keyof FilterValues;

/** Active filters as removable chips, in plain words (activeFilterChips in main's page class). */
export function filterChips(values: FilterValues, therapists: Option[], reasons: Option[]): { key: FilterKey; label: string }[] {
  const chips: { key: FilterKey; label: string }[] = [];

  if (values.search !== '') chips.push({ key: 'search', label: `Search: ${values.search}` });
  if (values.status !== 'all') chips.push({ key: 'status', label: `Status: ${optionLabel(STATUS_OPTIONS, values.status)}` });
  if (values.therapist !== '') chips.push({ key: 'therapist', label: `Therapist: ${therapists.find((option) => option.value === values.therapist)?.label ?? 'Therapist'}` });
  if (values.type !== 'all') chips.push({ key: 'type', label: `Type: ${optionLabel(TYPE_OPTIONS, values.type)}` });
  if (values.reason !== 'all') chips.push({ key: 'reason', label: `Reason: ${reasons.find((option) => option.value === values.reason)?.label ?? 'Unknown'}` });
  if (values.source !== 'all') chips.push({ key: 'source', label: optionLabel(SOURCE_OPTIONS, values.source) });

  return chips;
}

/** The filter row (Search, Status, Therapist, Type, Error reason, Source, Clear filters) and the chips under it. */
export function Filters({
  values,
  therapists,
  reasons,
  chips,
  onChange,
  onRemove,
  onClear,
}: {
  values: FilterValues;
  therapists: Option[];
  reasons: Option[];
  chips: { key: FilterKey; label: string }[];
  onChange: (key: FilterKey, value: string) => void;
  onRemove: (key: FilterKey) => void;
  onClear: () => void;
}) {
  const [searchText, setSearchText] = useState(values.search);

  // The timer must write on the latest URL, not the one from the keystroke that started it.
  const change = useRef(onChange);
  useEffect(() => {
    change.current = onChange;
  });

  // The URL changed (a removed chip, Clear filters): show its search, keeping the typed spaces otherwise.
  const [applied, setApplied] = useState(values.search);
  if (applied !== values.search) {
    setApplied(values.search);
    if (searchText.trim() !== values.search) {
      setSearchText(values.search);
    }
  }

  useEffect(() => {
    if (searchText.trim() === values.search) {
      return;
    }
    const timer = window.setTimeout(() => change.current('search', searchText.trim()), 300);

    return () => window.clearTimeout(timer);
  }, [searchText, values.search]);

  return (
    <>
      <div className={`${ROOT}__filters`} role="search" aria-label="Message filters">
        <div className={`${ROOT}__field ${ROOT}__field--search`}>
          <label htmlFor="whatsapp-reminders-search">Search</label>
          <div className={`${ROOT}__search`}>
            <SearchIcon aria-hidden="true" />
            <input
              id="whatsapp-reminders-search"
              type="search"
              placeholder="Name, file number or phone"
              value={searchText}
              onChange={(event) => setSearchText(event.target.value)}
            />
          </div>
        </div>

        <SelectField id="whatsapp-reminders-status" label="Status" value={values.status} options={STATUS_OPTIONS} onChange={(value) => onChange('status', value)} />

        <div className={`${ROOT}__field`}>
          <span className={`${ROOT}__field-label`} id="whatsapp-reminders-therapist-label">Therapist</span>
          <TherapistDropdown options={therapists} value={values.therapist} onChange={(value) => onChange('therapist', value)} />
        </div>

        <SelectField id="whatsapp-messages-type" label="Type" value={values.type} options={TYPE_OPTIONS} onChange={(value) => onChange('type', value)} />

        <SelectField
          id="whatsapp-reminders-reason"
          label="Error reason"
          value={values.reason}
          options={[{ value: 'all', label: 'All reasons' }, ...reasons]}
          onChange={(value) => onChange('reason', value)}
        />

        <SelectField id="whatsapp-reminders-source" label="Source" value={values.source} options={SOURCE_OPTIONS} onChange={(value) => onChange('source', value)} />

        {chips.length > 0 ? (
          <div className={`${ROOT}__field ${ROOT}__field--action`}>
            <button type="button" className={`${ROOT}__button`} onClick={onClear}>Clear filters</button>
          </div>
        ) : null}
      </div>

      {chips.length > 0 ? (
        <ul className={`${ROOT}__chips`} aria-label="Active filters">
          {chips.map((chip) => (
            <li key={chip.key}>
              <button type="button" className={`${ROOT}__chip`} onClick={() => onRemove(chip.key)} aria-label={`Remove filter ${chip.label}`}>
                <span>{chip.label}</span>
                <XIcon aria-hidden="true" />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </>
  );
}

function SelectField({ id, label, value, options, onChange }: { id: string; label: string; value: string; options: readonly Option[]; onChange: (value: string) => void }) {
  return (
    <div className={`${ROOT}__field`}>
      <label htmlFor={id}>{label}</label>
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        {options.map((option) => (
          <option key={option.value} value={option.value}>{option.label}</option>
        ))}
      </select>
    </div>
  );
}

/** "Search, then pick one": main's details dropdown with Find a therapist, All therapists and the list. */
function TherapistDropdown({ options, value, onChange }: { options: Option[]; value: string; onChange: (value: string) => void }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const root = useRef<HTMLDetailsElement>(null);

  useEffect(() => {
    if (!open) {
      return;
    }
    const outside = (event: MouseEvent) => {
      if (root.current !== null && !root.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('click', outside);

    return () => document.removeEventListener('click', outside);
  }, [open]);

  const choose = (next: string) => {
    onChange(next);
    setOpen(false);
  };
  const needle = query.toLowerCase();

  return (
    <details
      ref={root}
      className={`${ROOT}__combobox`}
      open={open}
      onToggle={(event) => setOpen(event.currentTarget.open)}
      onKeyDown={(event) => {
        if (event.key === 'Escape' && open) {
          event.stopPropagation();
          setOpen(false);
          root.current?.querySelector('summary')?.focus();
        }
      }}
    >
      <summary aria-labelledby="whatsapp-reminders-therapist-label">
        <span>{value !== '' ? (options.find((option) => option.value === value)?.label ?? 'Therapist') : 'All therapists'}</span>
        <ChevronDownIcon aria-hidden="true" />
      </summary>
      <div className={`${ROOT}__combobox-menu`}>
        <input type="search" placeholder="Find a therapist" aria-label="Find a therapist" value={query} onChange={(event) => setQuery(event.target.value)} />
        <button type="button" className={`${ROOT}__option${value === '' ? ` ${ROOT}__option--active` : ''}`} onClick={() => choose('')}>All therapists</button>
        {options.length === 0 ? (
          <span className={`${ROOT}__empty-option`}>No therapists yet.</span>
        ) : (
          options
            .filter((option) => needle === '' || option.label.toLowerCase().includes(needle))
            .map((option) => (
              <button
                key={option.value}
                type="button"
                className={`${ROOT}__option${value === option.value ? ` ${ROOT}__option--active` : ''}`}
                onClick={() => choose(option.value)}
              >
                {option.label}
              </button>
            ))
        )}
      </div>
    </details>
  );
}
