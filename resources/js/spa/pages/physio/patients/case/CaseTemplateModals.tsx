import { Combobox } from '@/components/common/Combobox';
import { Field } from '@/components/common/Field';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalHint, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { SoftButton } from '@/components/common/SoftButton';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import {
  useDeleteCaseTemplateEntry,
  type CaseAssessment,
  type CaseDetail,
} from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';
import { useFieldsDirty } from './useFieldsDirty';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

export function AssignTemplateModal({
  data,
  form,
  onAssigned,
}: {
  data: CaseDetail;
  form: FormModalState<{ template_id: string }, never>;
  /** After the save: the page opens the new form beside the list, ready to fill (filling is inline, so one button). */
  onAssigned: (name: string) => void;
}) {
  const assign = () => {
    const selected = data.assignable_templates.find((item) => item.id === form.fields.template_id);
    form.submitWith({
      onSuccess: () => {
        if (selected) onAssigned(selected.name);
      },
    });
  };
  const dirty = useFieldsDirty(form.open, form.fields);
  const count = data.assignable_templates.length;

  return (
    <FormModal
      title={text('assign_template')}
      subtitle={text('assign_template_subtitle')}
      dialogId="assign-template"
      size="form"
      frame="physio"
      mobileFullScreen
      footer={
        <SoftButton type="submit" form="assign-form" writes tone="primary" size="modal" busy={form.pending}>
          {text('assign')}
        </SoftButton>
      }
      footerCancel
      busyLabel={text('assigning')}
      formId="assign-form"
      dirty={dirty}
      {...form.modal}
      onSubmit={assign}
    >
      <PhysioModalForm id="assign-form" pending={form.pending} onSubmit={assign}>
        <ModalSection>
          <Text weight="medium">{text('assign_template_lead')}</Text>
          <ModalHint>{text('assign_template_copy')}</ModalHint>
          <Field id="assign-select" label={text('template')} required error={form.errors.template_id}>
            <Combobox
              id="assign-select"
              options={data.assignable_templates}
              getKey={(row) => row.id}
              value={form.fields.template_id}
              onChange={(row) => form.set({ template_id: row.id })}
              matches={(row, query) => row.name.toLowerCase().includes(query)}
              placeholder={text('select_a_template')}
              searchPlaceholder={text('search_templates_by_name')}
              emptyText={text('no_templates_match_that_name')}
              invalid={Boolean(form.errors.template_id)}
              renderValue={(row) => row.name}
              renderOption={(row) => row.name}
            />
          </Field>
          <ModalHint>{count === 1 ? text('templates_available_one') : text('templates_available_many', { count })}</ModalHint>
        </ModalSection>
      </PhysioModalForm>
    </FormModal>
  );
}

/** "Remove assigned template": the name, and that its answers go with it. */
export function RemoveTemplateModal({
  patientId,
  caseId,
  entry,
  onClose,
}: {
  patientId: string;
  caseId: string;
  entry: CaseAssessment | null;
  onClose: () => void;
}) {
  const remove = useDeleteCaseTemplateEntry(patientId, caseId);
  const [before, after] = text('remove_template_lead', { name: '\u0000' }).split('\u0000');

  return (
    <ConfirmModal
      writes
      title={text('remove_template_title')}
      subtitle={text('remove_template_subtitle')}
      dialogId="remove-assignment"
      variant="danger"
      open={entry !== null}
      locked={remove.isPending}
      busy={remove.isPending}
      busyLabel={text('removing')}
      onClose={onClose}
      confirmLabel={text('remove_template')}
      onConfirm={() => {
        if (entry) remove.mutate(entry.id, { onSuccess: onClose });
      }}
    >
      <Text>
        {before}
        <strong>{entry?.name ?? ''}</strong>
        {after ?? ''}
      </Text>
      <Text tone="muted">{text('remove_template_copy')}</Text>
    </ConfirmModal>
  );
}
