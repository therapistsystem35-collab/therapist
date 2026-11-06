import { ErrorState } from '@/components/common/ErrorState';
import { FileTextIcon, Icon, PlusIcon, SquarePenIcon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { RadioGroup } from '@/components/common/RadioGroup';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SettingsSection } from '@/components/common/SettingsSection';
import {
  useSaveTemplate,
  useTemplateOptions,
  useTemplates,
  type TemplateCard,
  type TemplateFields,
  type TemplateOptions,
} from '@/lib/api/admin/templates';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const blank = (): TemplateFields => ({ owner_type: 'admin', therapist_id: '', name: '', desc: '', type: '', applies_to_case: true, applies_to_session: false });

export function TemplatesPage() {
  usePageMeta({ title: t('admin.templates.templates'), breadcrumbs: [{ url: null, label: t('admin.templates.templates') }] });
  const list = useTemplates();
  const options = useTemplateOptions();
  const form = useFormModal(useSaveTemplate(), {
    empty: blank,
    variables: (fields, card: TemplateCard | null) => ({ ...fields, id: card?.id }),
  });
  const rows = list.data ?? [];

  return (
    <Page>
      <PageHeader
        title={t('admin.templates.templates')}
        subtitle={t('admin.templates.manage_form_templates_for_admin_and_therapist_workflows')}
        actions={<Button type="button" variant="primary" icon={<Icon icon={PlusIcon} />} onClick={() => form.openWith()}>{t('admin.templates.create_template')}</Button>}
      />
      {list.isError && list.data === undefined ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : rows.length === 0 && !list.isLoading ? (
        <EmptyState icon={FileTextIcon} title={t('admin.templates.no_templates_yet')} description={t('admin.templates.click_create_template_to_add_the_first_form')} />
      ) : (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3" aria-label={t('admin.templates.template_library')}>
          {rows.map((row) => (
            <Card
              key={row.id}
              title={(
                <span className="flex flex-wrap items-center gap-2">
                  <span>{row.name}</span>
                  {row.is_default ? <Badge tone="neutral">{t('admin.templates.default')}</Badge> : null}
                </span>
              )}
              subtitle={row.desc}
              actions={<Button type="button" variant="secondary" icon={<Icon icon={SquarePenIcon} />} onClick={() => form.openWith(row.edit, row)}>{t('admin.templates.edit_template')}</Button>}
            >
              <DescriptionList
                columns={2}
                items={[
                  { label: t('admin.templates.owner'), value: row.owner_label },
                  { label: t('admin.templates.type'), value: row.type_label },
                  { label: t('admin.templates.applies_to'), value: row.applies_to },
                  { label: t('admin.templates.fields'), value: String(row.fields_count) },
                ]}
              />
            </Card>
          ))}
        </div>
      )}
      <TemplateModal form={form} options={options.data} />
    </Page>
  );
}

function TemplateModal({ form, options }: { form: FormModalState<TemplateFields, TemplateCard>; options?: TemplateOptions }) {
  const { fields, errors, set } = form;
  const editing = form.target !== null;
  const prefix = editing ? 'edit' : 'create';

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
        <SettingsSection title={t('admin.templates.ownership')}>
          <div className="flex flex-col gap-3">
            <RadioGroup name={`${prefix}-owner`} value={fields.owner_type} options={[{ value: 'admin', label: t('admin.templates.me_administrator') }, { value: 'therapist', label: t('admin.templates.therapist') }]} onChange={(value) => set(value === 'admin' ? { owner_type: value, therapist_id: '' } : { owner_type: value })} />
            {fields.owner_type === 'therapist' ? (
              <Field id={`${prefix}-clinician`} label={t('admin.templates.therapist')} required error={errors.therapist_id}>
                <Select id={`${prefix}-clinician`} required value={fields.therapist_id} onChange={(event) => set({ therapist_id: event.target.value })}>
                  <option value="">{t('admin.templates.select_an_active_therapist')}</option>
                  {(options?.therapists ?? []).map((therapist) => <option key={therapist.id} value={therapist.id}>{therapist.label}</option>)}
                </Select>
              </Field>
            ) : null}
            <p>{t('admin.templates.platform_default')}{fields.owner_type === 'admin' ? t('admin.templates.yes_platform_default') : t('admin.templates.no_owned_by_clinician')}</p>
          </div>
        </SettingsSection>
        <SettingsSection title={t('admin.templates.details')}>
          <div className="flex flex-col gap-3">
            <Field id={`${prefix}-name`} label={t('admin.templates.name')} required error={errors.name}>
              <Input id={`${prefix}-name`} required minLength={1} maxLength={255} value={fields.name} onChange={(event) => set({ name: event.target.value })} />
            </Field>
            <Field id={`${prefix}-desc`} label={t('admin.templates.description')} required error={errors.desc}>
              <Textarea id={`${prefix}-desc`} required minLength={1} maxLength={5000} rows={3} value={fields.desc} onChange={(event) => set({ desc: event.target.value })} />
            </Field>
            <Field id={`${prefix}-type`} label={t('admin.templates.type')} required error={errors.type}>
              <Select id={`${prefix}-type`} required value={fields.type} onChange={(event) => set({ type: event.target.value })}>
                <option value="">{t('admin.templates.select_a_type')}</option>
                {(options?.types ?? []).map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
              </Select>
            </Field>
            <Checkbox checked={fields.applies_to_case} label={t('admin.templates.case')} onCheckedChange={(checked) => set({ applies_to_case: checked })} />
            <Checkbox checked={fields.applies_to_session} label={t('admin.templates.session')} onCheckedChange={(checked) => set({ applies_to_session: checked })} />
            {errors.applies_to_case ? <p>{errors.applies_to_case}</p> : null}
          </div>
        </SettingsSection>
      </div>
    </FormModal>
  );
}
