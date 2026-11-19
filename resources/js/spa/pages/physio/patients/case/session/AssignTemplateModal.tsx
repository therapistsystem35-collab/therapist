import { useState } from 'react';
import { Combobox } from '@/components/common/Combobox';
import { Field } from '@/components/common/Field';
import { FormModal } from '@/components/common/modal/FormModal';
import { PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalIntro, ModalNote } from '@/components/common/session/SessionModalParts';
import { ModalSection } from '@/components/common/SectionLabel';
import { useAssignSessionTemplate } from '@/lib/api/physio/caseSession';
import type { NamedOption } from '@/lib/api/types';
import { panelChoice, panelText } from './sessionFormat';
import { useOpenFields } from './useOpenFields';

const FORM_ID = 'session-assign-form';

/** Assign template (the Filament assign modal): a searchable list of the active templates. */
export function AssignTemplateModal({
  patientId,
  caseId,
  sessionId,
  templates,
  open,
  onClose,
}: {
  patientId: string;
  caseId: string;
  sessionId: string;
  templates: NamedOption[];
  open: boolean;
  onClose: () => void;
}) {
  const assign = useAssignSessionTemplate(patientId, caseId, sessionId);
  const { fields, set } = useOpenFields(open, () => ({ templateId: '' }));
  const [missing, setMissing] = useState(false);
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    setMissing(false);
  }
  const error = missing ? panelText('select_template_error') : assign.fieldErrors.template_id;
  const close = () => {
    assign.reset();
    onClose();
  };
  const submit = () => {
    if (fields.templateId === '') {
      setMissing(true);
      return;
    }
    assign.mutate(fields.templateId, { onSuccess: onClose });
  };

  return (
    <FormModal
      title={panelText('assign_title')}
      subtitle={panelText('assign_subtitle')}
      dialogId="assign-template"
      size="form"
      frame="physio"
      mobileFullScreen
      open={open}
      onClose={close}
      busy={assign.isPending}
      formId={FORM_ID}
      submitLabel={panelText('assign')}
      busyLabel={panelText('assigning')}
    >
      <PhysioModalForm id={FORM_ID} pending={assign.isPending} onSubmit={submit}>
        <ModalSection>
          <ModalIntro lead={panelText('assign_lead')}>{panelText('assign_copy')}</ModalIntro>
          <Field id="session-assign-pick" label={panelText('field_template')} required error={error}>
            <Combobox
              id="session-assign-pick"
              options={templates}
              getKey={(row) => row.id}
              value={fields.templateId}
              onChange={(row) => { setMissing(false); set({ templateId: row.id }); }}
              matches={(row, query) => row.name.toLowerCase().includes(query)}
              placeholder={panelText('select_template')}
              searchPlaceholder={panelText('search_templates')}
              emptyText={panelText('no_templates_match')}
              invalid={Boolean(error)}
              renderValue={(row) => row.name}
              renderOption={(row) => row.name}
            />
          </Field>
          <ModalNote>{panelChoice('templates_available', templates.length)}</ModalNote>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}
