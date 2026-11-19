import { ModalBodyEnd } from '@/components/common/casepage/ModalBodyPad';
import { LayoutPrefRow } from '@/components/common/casepage/LayoutPrefRow';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalHint } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { SoftButton } from '@/components/common/SoftButton';
import { t } from '@/lib/i18n/t';
import type { CaseLayout } from './caseLayoutPrefs';

const text = (key: string): string => t(`physio.patients_case_detail_page.${key}`);
const stateWord = (on: boolean): string => (on ? text('layout_on') : text('layout_off'));

/** "Page layout" (Filament case-layout-settings-modal): five switches, saved in this browser. Overview and Sessions always show. */
export function CaseLayoutModal({ open, onClose, layout, onChange }: {
  open: boolean;
  onClose: () => void;
  layout: CaseLayout;
  onChange: (patch: Partial<CaseLayout>) => void;
}) {
  const row = (key: keyof CaseLayout, label: string, hint: string) => (
    <LayoutPrefRow
      id={`layout-${key}`}
      label={label}
      hint={hint}
      checked={layout[key]}
      stateLabel={stateWord(layout[key])}
      switchLabel={t('physio.patients_case_detail_page.layout_show', { section: label })}
      onChange={(checked) => onChange({ [key]: checked })}
    />
  );

  return (
    <FormModal
      title={text('page_layout')}
      subtitle={text('page_layout_subtitle')}
      dialogId="case-layout-settings"
      size="form"
      frame="physio"
      mobileFullScreen
      open={open}
      onClose={onClose}
      confirmDiscard={false}
      footer={<SoftButton tone="primary" size="modal" onClick={onClose}>{text('done')}</SoftButton>}
    >
      <ModalSection label={text('layout_case_page')} labelId="layout-section-case">
        {row('showReferral', text('referral_and_assessment'), text('layout_referral_hint'))}
      </ModalSection>
      <ModalSection label={text('layout_session_body')} labelId="layout-section-session">
        {row('showPainProgression', text('pain_progression'), text('layout_pain_hint'))}
        {row('showTreatment', text('treatment'), text('layout_treatment_hint'))}
        {row('showExercises', text('exercises'), text('layout_exercises_hint'))}
        {row('showTemplates', text('templates'), text('layout_templates_hint'))}
      </ModalSection>
      <ModalSection>
        <ModalHint>{text('layout_footer_hint')}</ModalHint>
      </ModalSection>
      <ModalBodyEnd />
    </FormModal>
  );
}
