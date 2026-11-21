import { useMemo } from 'react';
import { Text } from '@/components/common/Text';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import { FormSection } from '@/components/common/FormSection';
import { Textarea } from '@/components/common/Textarea';
import { FormBuilder, newFormQuestionUid, splitQuestionErrors, type FormBuilderTypes } from '@/components/common/canvas/form-builder';
import { FormModal } from '@/components/common/modal/FormModal';
import type { TemplateCard, TemplateFields, TemplateOptions } from '@/lib/api/admin/templates';
import type { FormModalState } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';

export const blankAdminTemplate = (): TemplateFields => ({ owner_type: 'admin', therapist_id: '', name: '', desc: '', type: '', applies_to_case: true, applies_to_session: false, fields: [] });

const NO_LOCKED_IDS: ReadonlySet<number> = new Set();
const noop = () => undefined;

/** Create or edit a template on the admin library: owner (admin or one therapist), details, type and context. */
export function AdminTemplateModal({ form, options }: { form: FormModalState<TemplateFields, TemplateCard>; options?: TemplateOptions }) {
  const { fields, errors, set } = form;
  const editing = form.target !== null;
  const prefix = editing ? 'edit' : 'create';
  const builder = options?.field_builder;
  const types = useMemo<FormBuilderTypes | null>(() => (builder === undefined ? null : {
    options: builder.type_options,
    choice: builder.option_types,
    multiChoice: 'multiselect',
    scale: builder.scale_type,
    section: builder.section_type,
    text: 'text',
    textarea: 'textarea',
    number: 'number',
    date: 'date',
    boolean: 'boolean',
  }), [builder]);
  const byIndex = useMemo(() => splitQuestionErrors(errors, 'newTemplate_fields'), [errors]);

  return (
    <FormModal
      title={editing ? t('admin.templates.edit_template') : t('admin.templates.create_template')}
      subtitle={editing ? t('admin.templates.update_ownership_type_and_where_this_form_template') : t('admin.templates.define_ownership_type_and_where_this_form_template')}
      dialogId={`${prefix}-form-blueprint`}
      busyLabel={t('admin.templates.saving')}
      submitLabel={editing ? t('admin.templates.save_changes') : t('admin.templates.create_template')}
      {...form.modal}
    >
      <div className="flex flex-col gap-4">
        <FormSection title={t('admin.templates.ownership')}>
          <RadioGroup name={`${prefix}-owner`} value={fields.owner_type} options={[{ value: 'admin', label: t('admin.templates.me_administrator') }, { value: 'therapist', label: t('admin.templates.therapist') }]} onChange={(value) => set(value === 'admin' ? { owner_type: value, therapist_id: '' } : { owner_type: value })} />
          {fields.owner_type === 'therapist' ? (
            <Field id={`${prefix}-clinician`} label={t('admin.templates.therapist')} hint={t('admin.templates.active_accounts_only')} required error={errors.therapist_id}>
              <Select id={`${prefix}-clinician`} required value={fields.therapist_id} onChange={(event) => set({ therapist_id: event.target.value })}>
                <option value="">{t('admin.templates.select_an_active_therapist')}</option>
                {(options?.therapists ?? []).map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
              </Select>
            </Field>
          ) : null}
          <Field id={`${prefix}-default`} label={t('admin.templates.platform_default')} hint={t('admin.templates.set_from_owner')}>
            <Input id={`${prefix}-default`} readOnly value={fields.owner_type === 'admin' ? t('admin.templates.yes_platform_default') : t('admin.templates.no_owned_by_clinician')} />
          </Field>
        </FormSection>
        <FormSection title={t('admin.templates.details')}>
          <Field id={`${prefix}-name`} label={t('admin.templates.name')} hint={t('admin.templates.name_hint')} required error={errors.name}>
            <Input id={`${prefix}-name`} required minLength={1} maxLength={255} placeholder={t('admin.templates.name_placeholder')} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
          </Field>
          <Field id={`${prefix}-desc`} label={t('admin.templates.description')} hint={t('admin.templates.desc_hint')} required error={errors.desc}>
            <Textarea id={`${prefix}-desc`} required minLength={1} maxLength={5000} rows={3} placeholder={t('admin.templates.description_placeholder')} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
          </Field>
          <Field id={`${prefix}-type`} label={t('admin.templates.type')} required error={errors.type}>
            <Select id={`${prefix}-type`} required value={fields.type} onChange={(event) => set({ type: event.target.value })}>
              <option value="">{t('admin.templates.select_a_type')}</option>
              {(options?.types ?? []).map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
            </Select>
          </Field>
          <Checkbox checked={fields.applies_to_case} label={t('admin.templates.case')} onCheckedChange={(checked) => set({ applies_to_case: checked })} />
          <Checkbox checked={fields.applies_to_session} label={t('admin.templates.session')} onCheckedChange={(checked) => set({ applies_to_session: checked })} />
          {errors.applies_to_case ? <Text>{errors.applies_to_case}</Text> : null}
        </FormSection>
        {!editing && builder !== undefined && types !== null ? (
          <FormSection title={t('admin.templates.fields')} description={t('admin.templates.fields_hint')}>
            <FormBuilder
              headerless
              title=""
              description=""
              onTitleChange={noop}
              onDescriptionChange={noop}
              questions={fields.fields ?? []}
              onQuestionsChange={(rows) => set({ fields: rows })}
              createQuestion={(type) => ({ ...builder.empty_field, uid: newFormQuestionUid(), type, options: [] })}
              types={types}
              scaleBounds={{ min: builder.scale_min, max: builder.scale_max }}
              lockedIds={NO_LOCKED_IDS}
              errors={{ questions: errors.newTemplate_fields, byIndex }}
            />
          </FormSection>
        ) : null}
      </div>
    </FormModal>
  );
}
