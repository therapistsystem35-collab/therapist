import { lazy, Suspense, useMemo, useRef, useState } from 'react';
import { Combobox } from '@/components/common/Combobox';
import { ErrorState } from '@/components/common/ErrorState';
import { Field } from '@/components/common/Field';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { ModalBodyPad } from '@/components/common/casepage/ModalBodyPad';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalHint, PhysioModalForm } from '@/components/common/modal/PhysioModalForm';
import { ModalSection } from '@/components/common/SectionLabel';
import { SoftButton } from '@/components/common/SoftButton';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import {
  useCaseTemplateEntry,
  useDeleteCaseTemplateEntry,
  useSaveCaseTemplateEntry,
  type CaseAssessment,
  type CaseDetail,
} from '../../../../lib/api/physio/cases';
import type { FormModalState } from '../../../../lib/hooks/useFormModal';
import { useFieldsDirty } from './useFieldsDirty';

// SurveyJS (~360 KB gzipped) loads when a template entry opens, not with the case page that imports these modals.
const SurveyForm = lazy(() => import('@/components/common/canvas/survey/SurveyForm').then((m) => ({ default: m.SurveyForm })));

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

export function AssignTemplateModal({
  data,
  form,
  onFill,
}: {
  data: CaseDetail;
  form: FormModalState<{ template_id: string }, never>;
  onFill: (name: string) => void;
}) {
  const assignAndFill = () => {
    const selected = data.assignable_templates.find((item) => item.id === form.fields.template_id);
    form.submitWith({
      onSuccess: () => {
        if (selected) onFill(selected.name);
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
        <div className="flex flex-wrap gap-2">
          <SoftButton type="button" writes tone="neutral" size="modal" disabled={form.pending} onClick={form.submit}>
            {text('assign_only')}
          </SoftButton>
          <SoftButton type="submit" form="assign-form" writes tone="primary" size="modal" busy={form.pending}>
            {text('assign_fill')}
          </SoftButton>
        </div>
      }
      footerCancel
      busyLabel={text('assigning')}
      formId="assign-form"
      dirty={dirty}
      {...form.modal}
      onSubmit={assignAndFill}
    >
      <PhysioModalForm id="assign-form" pending={form.pending} onSubmit={assignAndFill}>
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

export type TemplateTarget = { entry: CaseAssessment; mode: 'fill' | 'view' };

/** Fill or view one assigned template: its SurveyJS form in a modal. Viewing and closed cases are read-only. */
export function TemplateEntryModal({
  patientId,
  caseId,
  target,
  onClose,
}: {
  patientId: string;
  caseId: string;
  target: TemplateTarget | null;
  onClose: () => void;
}) {
  const entry = useCaseTemplateEntry(patientId, caseId, target?.entry.id ?? null);
  const save = useSaveCaseTemplateEntry(patientId, caseId);
  const reader = useRef<() => Record<string, unknown>>(null);
  const [answers, setAnswers] = useState<Record<string, unknown> | null>(null);
  const loaded = entry.data;
  const canEdit = target?.mode === 'fill' && loaded !== undefined && !loaded.read_only;
  const dirty = answers !== null;
  const subtitle = canEdit ? text('fill_subtitle') : loaded?.read_only ? text('preview_closed_subtitle') : text('preview_subtitle');

  // The server keys its 422s `answers.field_{id}`; the survey names its questions `field_{id}`.
  const errors = useMemo(
    () => Object.fromEntries(Object.entries(save.fieldErrors).map(([key, message]) => [key.replace(/^answers\./, ''), message])),
    [save.fieldErrors],
  );

  const close = () => {
    if (save.isPending) return;
    save.reset();
    setAnswers(null);
    onClose();
  };

  const submit = () => {
    if (!target || save.isPending) return;
    save.mutate(
      { entryId: target.entry.id, answers: reader.current?.() ?? answers ?? loaded?.answers ?? {} },
      {
        onSuccess: () => {
          setAnswers(null);
          onClose();
        },
      },
    );
  };

  return (
    <FormModal
      title={loaded?.name ?? target?.entry.name ?? text('template_details')}
      subtitle={subtitle}
      dialogId="case-entry-modal"
      size="lg"
      frame="physio"
      mobileFullScreen
      open={target !== null}
      onClose={close}
      busy={save.isPending}
      locked={save.isPending}
      dirty={dirty}
      footer={
        canEdit ? (
          <SoftButton writes tone="primary" size="modal" busy={save.isPending} busyLabel={text('saving')} onClick={submit}>
            {text('save_answers')}
          </SoftButton>
        ) : undefined
      }
      footerCancel={canEdit}
    >
      <ModalBodyPad>
        {loaded !== undefined ? (
          <>
            {save.isError && (
              <p role="alert" className="text-destructive">
                {Object.values(save.fieldErrors)[0] ?? t('physio.patients_case_detail_page.save_error')}
              </p>
            )}
            <Suspense fallback={<PageSkeleton variant="form" />}>
              <SurveyForm
                readAnswers={reader}
                key={loaded.id}
                schema={loaded.schema}
                data={loaded.answers}
                errors={errors}
                readOnly={!canEdit}
                onChange={canEdit ? setAnswers : undefined}
              />
            </Suspense>
          </>
        ) : entry.isError ? (
          <ErrorState size="compact" onRetry={() => void entry.refetch()} retrying={entry.isFetching} />
        ) : (
          <PageSkeleton variant="form" />
        )}
      </ModalBodyPad>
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
