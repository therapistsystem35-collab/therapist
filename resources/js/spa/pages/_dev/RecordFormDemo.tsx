import { useState } from 'react';
import { Card } from '@/components/common/Card';
import { Field } from '@/components/common/Field';
import { InfoChip } from '@/components/common/InfoChip';
import { InfoActions, InfoGroup, InfoGroups } from '@/components/common/InfoGroup';
import { Input } from '@/components/common/Input';
import { LockedValue } from '@/components/common/LockedValue';
import { LockNotice, RecordFieldLabel, RecordFormCard, RecordFormFull, RecordFormGrid, RecordFormSection, RecordHeadBadges, RecordSaveBar } from '@/components/common/RecordForm';
import { StatePill } from '@/components/common/StatePill';
import { Textarea } from '@/components/common/Textarea';
import { RecordTitle } from '@/components/common/layout/RecordTitle';
import { Stack } from '@/components/common/layout/layout';
import { t } from '@/lib/i18n/t';

/**
 * Showcase of the record form kit (pages/physio/patients/SubjectiveInfoPage): RecordTitle, the "details" variant of
 * InfoGroups with stacked tiles, RecordFormCard with LockNotice and StatePill, the record LockedValue and RecordSaveBar.
 */
export function RecordFormDemo() {
  const key = (name: string) => t(`physio.patients_subjective_info_page.${name}`);
  const profileKey = (name: string) => t(`physio.patients_patient_profile_page.${name}`);
  const [email, setEmail] = useState('maya@example.test');
  const dirty = email !== 'maya@example.test';

  return (
    <Card>
      <Stack gap="4">
        <RecordTitle>{key('subjective_info')}</RecordTitle>
        <InfoGroups details>
          <InfoGroup title={profileKey('identity')} rows={[{ label: profileKey('file_number'), value: 'P-0015' }, { label: profileKey('age'), value: null }]} />
          <InfoGroup title={profileKey('contact')} rows={[{ label: profileKey('email'), value: 'maya@example.test' }]} />
          <InfoGroup details title={key('additional_details')} rows={[{ label: key('blood_type'), value: 'O+' }, { label: key('address'), value: null }]} />
          <InfoActions stacked label={profileKey('patient_shortcuts')}>
            <InfoChip label={profileKey('cases')} value={profileKey('none_yet')} to="/physio-dashboard/patients" />
            <InfoChip label={profileKey('next_visit')} value={profileKey('book_now')} onClick={() => undefined} />
          </InfoActions>
        </InfoGroups>
        <form id="record-form-demo" onSubmit={(event) => event.preventDefault()}>
          <RecordFormCard
            eyebrow={key('identity_contact')}
            subtitle={<LockNotice>{key('identity_locked')}</LockNotice>}
            aside={(
              <RecordHeadBadges>
                <StatePill tone="success">{t('physio.reports_access.label', { status: key('files_access_accepted') })}</StatePill>
                <StatePill tone="warning">{t('physio.reports_access.label', { status: key('files_access_pending') })}</StatePill>
                <StatePill tone="danger">{t('physio.reports_access.label', { status: key('files_access_declined') })}</StatePill>
              </RecordHeadBadges>
            )}
          >
            <RecordFormGrid>
              <Field id="rfd-first" label={<RecordFieldLabel>{key('first_name')}</RecordFieldLabel>}>
                <LockedValue appearance="record" id="rfd-first" value="Maya" />
              </Field>
              <Field id="rfd-email" label={<RecordFieldLabel>{key('email')}</RecordFieldLabel>}>
                <Input id="rfd-email" value={email} onChange={(event) => setEmail(event.target.value)} />
              </Field>
              <Field id="rfd-phone" label={<RecordFieldLabel>{key('tel')}</RecordFieldLabel>}>
                <LockedValue appearance="record" ltr id="rfd-phone" value="+961 81 995 000" />
              </Field>
              <RecordFormFull>
                <Field id="rfd-address" label={<RecordFieldLabel hint={key('address_hint')}>{key('address')}</RecordFieldLabel>}>
                  <LockedValue appearance="record" id="rfd-address" value="" multiline />
                </Field>
              </RecordFormFull>
            </RecordFormGrid>
            <RecordFormSection title={key('note')} description={key('fill_when_clinically_relevant')}>
              <Field id="rfd-note" label={<RecordFieldLabel>{key('clinical_note')}</RecordFieldLabel>}>
                <Textarea id="rfd-note" rows={3} />
              </Field>
            </RecordFormSection>
            <RecordSaveBar
              formId="record-form-demo"
              dirty={dirty}
              note={dirty ? key('unsaved_changes') : key('no_unsaved_changes')}
              saveLabel={key('save_changes')}
              discardLabel={key('discard')}
              onDiscard={dirty ? () => setEmail('maya@example.test') : undefined}
            />
          </RecordFormCard>
        </form>
      </Stack>
    </Card>
  );
}
