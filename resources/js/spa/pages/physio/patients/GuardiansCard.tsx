import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { GuardianConfirm } from '@/components/common/GuardianConfirm';
import { List, ListRow } from '@/components/common/List';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { SectionCard } from '@/components/common/SectionCard';
import { Text } from '@/components/common/Text';
import { Ltr } from '@/components/common/Ltr';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { useAddGuardian, usePatientGuardians, useRemoveGuardian, type GuardianFields, type PatientGuardian } from '@/lib/api/physio/guardians';
import { t } from '@/lib/i18n/t';

const RELATIONSHIPS: [string, string][] = [
  ['mother', 'relationship_mother'],
  ['father', 'relationship_father'],
  ['son', 'relationship_son'],
  ['daughter', 'relationship_daughter'],
  ['legal guardian', 'relationship_legal_guardian'],
  ['grandparent', 'relationship_grandparent'],
  ['sibling', 'relationship_sibling'],
  ['other', 'relationship_other'],
];

const blank = (): GuardianFields => ({ first_name: '', last_name: '', phone: '', relationship: '', confirmed: false });

/** A stored relationship is the English value, sometimes with a note: "other (aunt)". */
function relationshipText(stored: string): string {
  const match = RELATIONSHIPS.find(([value]) => stored === value || stored.startsWith(`${value} (`));
  if (!match) return stored;

  return `${t(`physio.patients.${match[1]}`)}${stored.slice(match[0].length)}`;
}

/** Who can see this patient in the portal and gets their messages: add a second guardian or remove a wrong one. */
export function GuardiansCard({ patientId }: { patientId: string }) {
  const guardians = usePatientGuardians(patientId);
  const remove = useRemoveGuardian(patientId);
  const [removing, setRemoving] = useState<PatientGuardian | null>(null);
  const adding = useFormModal(useAddGuardian(patientId), {
    empty: blank,
    variables: (fields) => fields,
  });
  const { fields, errors } = adding;

  if (guardians.isError && guardians.data === undefined) return <ErrorState size="compact" onRetry={() => void guardians.refetch()} retrying={guardians.isFetching} />;
  if (!guardians.data) return null;

  return (
    <SectionCard
      eyebrow={t('physio.guardians.title')}
      badge={<Button writes variant="secondary" type="button" onClick={() => adding.openWith(blank())}>{t('physio.guardians.add')}</Button>}
    >
      {guardians.data.length === 0 ? <Text>{t('physio.guardians.none')}</Text> : (
        <List>
          {guardians.data.map((guardian) => (
            <ListRow
              key={guardian.id}
              title={guardian.name}
              meta={<>{relationshipText(guardian.relationship)} · <Ltr>{guardian.phone}</Ltr></>}
              actions={<Button writes variant="danger" size="sm" type="button" onClick={() => setRemoving(guardian)}>{t('physio.guardians.remove')}</Button>}
            />
          ))}
        </List>
      )}

      <FormModal
        title={t('physio.guardians.add')}
        dialogId="guardian-add"
        submitLabel={t('physio.guardians.save')}
        cancelLabel={t('physio.guardians.cancel')}
        busyLabel={t('physio.guardians.saving')}
        {...adding.modal}
      >
        <Field id="g-first" label={t('physio.guardians.first_name')} error={errors.first_name} required>
          <Input id="g-first" value={fields.first_name} maxLength={100} onChange={(event) => adding.set({ first_name: event.target.value })} />
        </Field>
        <Field id="g-last" label={t('physio.guardians.last_name')} error={errors.last_name} required>
          <Input id="g-last" value={fields.last_name} maxLength={100} onChange={(event) => adding.set({ last_name: event.target.value })} />
        </Field>
        <Field id="g-phone" label={t('physio.guardians.phone')} error={errors.phone} required>
          <Input id="g-phone" type="tel" dir="ltr" value={fields.phone} maxLength={40} onChange={(event) => adding.set({ phone: event.target.value, confirmed: false })} />
        </Field>
        <Field id="g-rel" label={t('physio.patients.relationship')} error={errors.relationship} required>
          <Select id="g-rel" value={fields.relationship} onChange={(event) => adding.set({ relationship: event.target.value })}>
            <option value="">{t('physio.patients.select')}</option>
            {RELATIONSHIPS.map(([value, key]) => <option key={value} value={value}>{t(`physio.patients.${key}`)}</option>)}
          </Select>
        </Field>
        {errors.confirmed || fields.confirmed ? (
          <GuardianConfirm error={errors.confirmed} checked={fields.confirmed} label={t('physio.guardians.confirm')} onChange={(confirmed) => adding.set({ confirmed })} />
        ) : null}
      </FormModal>

      <ConfirmModal writes
        title={t('physio.guardians.remove_title')}
        subtitle={removing ? t('physio.guardians.remove_lead', { name: removing.name }) : undefined}
        dialogId="guardian-remove"
        open={removing !== null}
        locked={remove.isPending}
        busy={remove.isPending}
        busyLabel={t('physio.guardians.saving')}
        confirmLabel={t('physio.guardians.remove')}
        cancelLabel={t('physio.guardians.cancel')}
        variant="danger"
        onClose={() => setRemoving(null)}
        onConfirm={() => removing && remove.mutate(removing.id, { onSuccess: () => setRemoving(null) })}
      />
    </SectionCard>
  );
}
