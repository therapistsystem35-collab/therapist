import { useState, type ReactNode } from 'react';
import { Drawer } from '@/components/common/Drawer';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { GuardianConfirm } from '@/components/common/GuardianConfirm';
import { InlineLink } from '@/components/common/InlineLink';
import { List, ListRow } from '@/components/common/List';
import { Input } from '@/components/common/Input';
import { Ltr } from '@/components/common/Ltr';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { RowActions } from '@/components/common/RowActions';
import { ModalSection, SectionDivider } from '@/components/common/SectionLabel';
import { Select } from '@/components/common/Select';
import { SoftButton } from '@/components/common/SoftButton';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalFieldGrid, ModalPatientCard, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { useWriteLock } from '@/components/common/readOnly';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import {
  useAddGuardian,
  usePatientGuardians,
  useRemoveGuardian,
  useUpdateGuardian,
  type GuardianFields,
  type GuardianUpdate,
  type PatientGuardian,
} from '@/lib/api/physio/guardians';
import type { PhoneCountryOption } from '@/lib/phone';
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

/** Guardians shown in the Contact box; the rest are behind "+N more" (the side panel lists them all). */
const VISIBLE = 2;

/** The patient the guardian belongs to, for the form's patient card (as on New appointment). */
export type GuardianPatientCard = { initials: string; name: string; fileNo: string | null };

const blank = (): GuardianFields => ({ first_name: '', last_name: '', phone: '', relationship: '', confirmed: false });

/** The stored relationship's base value ("other (aunt)" → "other"), so the edit form's select shows it. */
function relationshipValue(stored: string): string {
  return RELATIONSHIPS.find(([value]) => stored === value || stored.startsWith(`${value} (`))?.[0] ?? '';
}

/** A stored relationship is the English value, sometimes with a note: "other (aunt)". */
function relationshipText(stored: string): string {
  const match = RELATIONSHIPS.find(([value]) => stored === value || stored.startsWith(`${value} (`));
  if (!match) return stored;

  return `${t(`physio.patients.${match[1]}`)}${stored.slice(match[0].length)}`;
}

/** The record pages' value link look (InlineLink variant="info") on a button: "+ Add guardian", "+2 more". */
const TEXT_ACTION =
  'cursor-pointer border-0 bg-transparent p-0 text-start text-[13px] leading-[1.4] font-semibold text-primary transition-colors duration-150 ease-[ease] outline-none hover:text-primary-ink focus-visible:rounded-[2px] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50 max-md:min-h-11';

function TextAction({ writes = false, onClick, children }: { writes?: boolean; onClick: () => void; children: ReactNode }) {
  const lock = useWriteLock(writes);

  return <button type="button" className={TEXT_ACTION} {...lock} onClick={onClick}>{children}</button>;
}

function GuardianPhone({ guardian }: { guardian: PatientGuardian }) {
  const tel = guardian.phone.trim().replace(/\s+/g, '');
  const shown = guardian.phone_display || guardian.phone;
  if (tel === '') return null;

  return <span className="shrink-0 whitespace-nowrap"><InlineLink variant="info" dir="ltr" href={`tel:${tel}`}>{shown}</InlineLink></span>;
}

type GuardianActions = { onEdit: (guardian: PatientGuardian) => void; onRemove: (guardian: PatientGuardian) => void };

/** Edit and Remove behind ⋮; Remove sorts last and asks first. */
function GuardianMenu({ guardian, onEdit, onRemove }: { guardian: PatientGuardian } & GuardianActions) {
  return (
    <RowActions
      label={guardian.name}
      touch
      items={[
        { label: t('physio.guardians.edit'), writes: true, onSelect: () => onEdit(guardian) },
        { label: t('physio.guardians.remove'), tone: 'danger', writes: true, onSelect: () => onRemove(guardian) },
      ]}
    />
  );
}

/**
 * One guardian in the Contact box: "Rana Khoury (Mother)  +961 71 111 333  ⋮". The name truncates first; when the
 * box is too narrow for one line the phone wraps under the name, and the menu always stays at the end.
 */
function GuardianLine({ guardian, ...actions }: { guardian: PatientGuardian } & GuardianActions) {
  const relationship = relationshipText(guardian.relationship);

  return (
    <div className="flex min-w-0 items-center gap-1.5" data-testid="contact-guardian">
      <div className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2">
        {/* dir="auto" here, not on the name: the ellipsis then cuts the end of the name in its own direction. */}
        <span dir="auto" className="max-w-full truncate" title={`${guardian.name} (${relationship})`}>
          {guardian.name}{' '}
          <span className="font-normal text-muted-foreground">(<span dir="auto">{relationship}</span>)</span>
        </span>
        <GuardianPhone guardian={guardian} />
      </div>
      <span className="-my-1.5 shrink-0">
        <GuardianMenu guardian={guardian} {...actions} />
      </span>
    </div>
  );
}

type GuardianForm = FormModalState<GuardianFields, PatientGuardian>;

/** Add and Edit: the New appointment modal's frame (patient card, then the guardian's fields two by two). */
function GuardianFormModal({ form, mode, patient, countries }: {
  form: GuardianForm;
  mode: 'add' | 'edit';
  patient: GuardianPatientCard;
  countries: PhoneCountryOption[];
}) {
  const { fields, errors } = form;
  const pending = form.modal.busy;
  const formId = `guardian-${mode}-form`;
  const id = (name: string) => `g-${mode}-${name}`;

  return (
    <FormModal
      title={mode === 'add' ? t('physio.guardians.add') : t('physio.guardians.edit_title')}
      subtitle={mode === 'add' ? t('physio.guardians.add_subtitle') : t('physio.guardians.edit_subtitle')}
      dialogId={`guardian-${mode}`}
      size="form"
      frame="physio"
      mobileFullScreen
      formId={formId}
      {...form.modal}
      footer={(
        <>
          <SoftButton tone="neutral" size="modal" disabled={pending} onClick={form.modal.onClose}>{t('physio.guardians.cancel')}</SoftButton>
          <SoftButton writes tone="primary" size="modal" type="submit" form={formId} busy={pending} busyLabel={t('physio.guardians.saving')}>{t('physio.guardians.save')}</SoftButton>
        </>
      )}
    >
      <PhysioModalForm id={formId} pending={pending} onSubmit={form.modal.onSubmit}>
        <ModalSection label={t('physio.guardians.section_patient')} labelId={`${formId}-patient`}>
          <ModalPatientCard initials={patient.initials} name={patient.name} fileNo={patient.fileNo} />
        </ModalSection>

        <SectionDivider />

        <ModalSection label={t('physio.guardians.label')} labelId={`${formId}-guardian`}>
          <ModalFieldGrid>
            <div className="min-w-0">
              <Field id={id('first')} label={t('physio.guardians.first_name')} error={errors.first_name} required>
                <Input id={id('first')} value={fields.first_name} maxLength={100} onChange={(event) => form.set({ first_name: event.target.value })} />
              </Field>
            </div>
            <div className="min-w-0">
              <Field id={id('last')} label={t('physio.guardians.last_name')} error={errors.last_name} required>
                <Input id={id('last')} value={fields.last_name} maxLength={100} onChange={(event) => form.set({ last_name: event.target.value })} />
              </Field>
            </div>
            <div className="min-w-0">
              <Field id={id('phone')} label={t('physio.guardians.phone')} error={errors.phone} required>
                <PhoneCountryInput
                  id={id('phone')}
                  ltr
                  options={countries}
                  value={fields.phone}
                  blurSync
                  errorKey="phone"
                  error={errors.phone}
                  onChange={(phone) => form.set({ phone, confirmed: false })}
                />
              </Field>
            </div>
            <div className="min-w-0">
              <Field id={id('rel')} label={t('physio.patients.relationship')} error={errors.relationship} required>
                <Select id={id('rel')} value={fields.relationship} onChange={(event) => form.set({ relationship: event.target.value })}>
                  <option value="">{t('physio.patients.select')}</option>
                  {RELATIONSHIPS.map(([value, key]) => <option key={value} value={value}>{t(`physio.patients.${key}`)}</option>)}
                </Select>
              </Field>
            </div>
          </ModalFieldGrid>
          {mode === 'add' && (errors.confirmed || fields.confirmed) ? (
            <GuardianConfirm error={errors.confirmed} checked={fields.confirmed} label={t('physio.guardians.confirm')} onChange={(confirmed) => form.set({ confirmed })} />
          ) : null}
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

/**
 * The Guardian row's value in the patient profile's Contact box: up to two guardians, "+N more" (a side panel with
 * all of them) and "+ Add guardian" / "+ Add another". Edit and Remove sit behind each guardian's ⋮.
 */
export function ContactGuardians({ patientId, patient }: { patientId: string; patient: GuardianPatientCard }) {
  const guardians = usePatientGuardians(patientId);
  const remove = useRemoveGuardian(patientId);
  const [removing, setRemoving] = useState<PatientGuardian | null>(null);
  const [listOpen, setListOpen] = useState(false);
  const adding = useFormModal<GuardianFields, GuardianFields, unknown, PatientGuardian>(useAddGuardian(patientId), {
    empty: blank,
    variables: (fields) => fields,
  });
  const editing = useFormModal<GuardianFields, GuardianUpdate, unknown, PatientGuardian>(useUpdateGuardian(patientId), {
    empty: blank,
    variables: (fields, target) => ({ guardianId: target?.id ?? '', fields }),
  });

  if (guardians.isError && guardians.data === undefined) return <ErrorState size="compact" onRetry={() => void guardians.refetch()} retrying={guardians.isFetching} />;
  if (!guardians.data) return null;

  const all = guardians.data.guardians;
  const countries = guardians.data.phoneCountries;
  const hidden = all.length - VISIBLE;
  const actions: GuardianActions = {
    onEdit: (guardian) => editing.openWith({
      first_name: guardian.first_name,
      last_name: guardian.last_name,
      phone: guardian.phone,
      relationship: relationshipValue(guardian.relationship),
      confirmed: false,
    }, guardian),
    onRemove: setRemoving,
  };

  return (
    <div className="flex min-w-0 flex-col gap-1.5">
      {all.slice(0, VISIBLE).map((guardian) => <GuardianLine key={guardian.id} guardian={guardian} {...actions} />)}

      <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
        {hidden > 0 ? <TextAction onClick={() => setListOpen(true)}>{t('physio.guardians.more', { count: hidden })}</TextAction> : null}
        <TextAction writes onClick={() => adding.openWith(blank())}>
          <span aria-hidden="true">+ </span>{all.length === 0 ? t('physio.guardians.add') : t('physio.guardians.add_another')}
        </TextAction>
      </div>

      <Drawer open={listOpen} title={t('physio.guardians.title')} onClose={() => setListOpen(false)}>
        <List label={t('physio.guardians.title')}>
          {all.map((guardian) => (
            <ListRow
              key={guardian.id}
              title={<span dir="auto">{guardian.name}</span>}
              meta={<>{relationshipText(guardian.relationship)} · <Ltr>{guardian.phone_display || guardian.phone}</Ltr></>}
              actions={<GuardianMenu guardian={guardian} {...actions} />}
            />
          ))}
        </List>
      </Drawer>

      <GuardianFormModal form={adding} mode="add" patient={patient} countries={countries} />
      <GuardianFormModal form={editing} mode="edit" patient={patient} countries={countries} />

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
    </div>
  );
}
