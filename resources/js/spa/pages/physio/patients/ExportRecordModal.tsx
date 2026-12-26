import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { CheckList } from '@/components/common/CheckList';
import { ChoiceCards } from '@/components/common/ChoiceCards';
import { DownloadIcon, FileTextIcon, FolderOpenIcon, Icon } from '@/components/common/icons';
import { FormModal } from '@/components/common/modal/FormModal';
import { Text } from '@/components/common/Text';
import { useQueuePanelExport } from '@/lib/api/queuePanelExport';
import { t } from '@/lib/i18n/t';

type Scope = 'full' | 'cases';

/** The record's sections, in the Filament modal's order (that order is the `sections[]` the server gets). */
const SECTIONS = ['personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases', 'notes'] as const;
type Section = (typeof SECTIONS)[number];

/** Cases only shows, and sends, just these two. */
const CASE_SECTIONS: readonly Section[] = ['cases', 'notes'];

const FORM_ID = 'export-record-form';

/** The Filament setScope: full checks every box; cases only checks cases and notes and drops the rest. */
function checksFor(scope: Scope): Record<Section, boolean> {
  return Object.fromEntries(SECTIONS.map((section) => [section, scope === 'full' || CASE_SECTIONS.includes(section)])) as Record<Section, boolean>;
}

const sectionLabels = (): Record<Section, string> => ({
  personal_info: t('physio.patients_patient_profile_page.export_section_personal_info'),
  referral: t('physio.patients_patient_profile_page.export_section_referral'),
  medications: t('physio.patients_patient_profile_page.export_section_medications'),
  medical_history: t('physio.patients_patient_profile_page.export_section_medical_history'),
  surgical_history: t('physio.patients_patient_profile_page.export_section_surgical_history'),
  rehabilitation: t('physio.patients_patient_profile_page.export_section_rehabilitation'),
  cases: t('physio.patients_patient_profile_page.export_section_cases'),
  notes: t('physio.patients_patient_profile_page.export_section_notes'),
});

/**
 * "Export patient record" (profile ⋮ → Export record), as the Filament export-modal partial: two scope cards, the
 * section checklist, Cancel and Export PDF. Every open starts on the full record with every box checked.
 * Any box can be unchecked; the request sends the checked ones as `sections`.
 */
export function ExportRecordModal({ patientId, name, fileNo, open, onClose }: {
  patientId: string;
  name: string;
  fileNo: string | null;
  open: boolean;
  onClose: () => void;
}) {
  const exporter = useQueuePanelExport('/physio-dashboard/exports/patient-record');
  const busy = exporter.isPending;
  const [scope, setScope] = useState<Scope>('full');
  const [checked, setChecked] = useState(() => checksFor('full'));
  const [wasOpen, setWasOpen] = useState(open);

  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setScope('full');
      setChecked(checksFor('full'));
    }
  }

  const visible = scope === 'full' ? SECTIONS : CASE_SECTIONS;
  const labels = sectionLabels();

  const changeScope = (next: string) => {
    const value: Scope = next === 'cases' ? 'cases' : 'full';
    setScope(value);
    setChecked(checksFor(value));
  };

  return (
    <FormModal
      title={t('physio.patients_patient_profile_page.export_patient_record')}
      subtitle={fileNo ? `${name} · ${t('physio.patients_patient_profile_page.file_no_value', { value: fileNo })}` : name}
      dialogId="export-record-modal"
      open={open}
      locked={busy}
      busy={busy}
      dirty={false}
      onClose={onClose}
      footerCancel
      footer={(
        <Button
          variant="primary"
          type="submit"
          form={FORM_ID}
          icon={<Icon icon={DownloadIcon} />}
          busy={busy}
          busyLabel={t('physio.patients_patient_profile_page.exporting_pdf')}
        >
          {t('physio.patients_patient_profile_page.export_pdf')}
        </Button>
      )}
    >
      <form id={FORM_ID} onSubmit={(event) => {
        event.preventDefault();
        if (busy) return;
        const sections = visible.filter((section) => checked[section]);
        exporter.mutate({ patient_id: patientId, sections }, { onSuccess: (queued) => { if (queued) onClose(); } });
      }}>
        <Text size="label" tone="muted">{t('physio.patients_patient_profile_page.export_hint')}</Text>
        <ChoiceCards
          label={t('physio.patients_patient_profile_page.export_scope')}
          value={scope}
          onChange={changeScope}
          options={[
            { value: 'full', icon: FileTextIcon, title: t('physio.patients_patient_profile_page.full_record'), description: t('physio.patients_patient_profile_page.full_record_description') },
            { value: 'cases', icon: FolderOpenIcon, title: t('physio.patients_patient_profile_page.cases_only'), description: t('physio.patients_patient_profile_page.cases_only_description') },
          ]}
        />
        <CheckList
          items={visible.map((section) => ({ value: section, label: labels[section], checked: checked[section] }))}
          onChange={(section, next) => setChecked((current) => ({ ...current, [section]: next }))}
        />
      </form>
    </FormModal>
  );
}
