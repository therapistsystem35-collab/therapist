import { createContext, useContext, useState, type ReactNode } from 'react';
import { ChevronsUpDownIcon } from '@/components/common/icons';
import { t } from '@/lib/i18n/t';

export type Person = { key: string; name: string; self: boolean; patientId: string };
type Selection = Pick<Person, 'key' | 'patientId'>;
type Scope = { selected?: Selection; choose: (value?: Selection) => void };
const PersonContext = createContext<Scope>({ choose: () => undefined });

// The selected file is session UI state only. The server authorizes each operation.
export function PersonProvider({ children }: { children: ReactNode }) {
  const [selected, choose] = useState<Selection>();
  return <PersonContext.Provider value={{ selected, choose }}>{children}</PersonContext.Provider>;
}

export const usePerson = () => useContext(PersonContext);
export function usePeople(people: Person[] = []) {
  const { selected } = usePerson();
  const person = people.find((p) => p.key === selected?.key) ?? people.find((p) => p.self) ?? people[0];
  return { people, person };
}

export function PersonPicker({ people, person, onPick }: ReturnType<typeof usePeople> & { onPick: Scope['choose'] }) {
  if (!person || people.length < 2) return null;
  return (
    <label className="pt-person min-h-11 max-w-full rounded-xl bg-(--care-tint) px-3 py-2 text-[0.95rem] font-bold text-(--care-blue)!">
      <bdi>{person.name}</bdi>
      <ChevronsUpDownIcon className="size-4" aria-hidden="true" />
      <select aria-label={t('patient.mobile.people')} value={person.key} onChange={(event) => onPick(people.find((p) => p.key === event.target.value))}>
        {people.map((p) => (
          <option key={p.key} value={p.key}>
            {p.name} · {p.self ? t('patient.mobile.self') : t('patient.profile_page.managed_profile')}
          </option>
        ))}
      </select>
    </label>
  );
}
