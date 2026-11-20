import { useState, type ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterMenuButton } from '@/components/common/FilterMenuButton';
import { Icon, PencilIcon, PlusIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { LabelledRowCard } from '@/components/common/LabelledRowCard';
import { Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Popover } from '@/components/common/Popover';
import { RowActions } from '@/components/common/RowActions';
import { SectionLabel } from '@/components/common/SectionLabel';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { useDeleteCategory, useSaveCategory, useSettingsCategories, type SettingsCategory, type SettingsCategoryType } from '../../../lib/api/physio/settings';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { Field } from './fields';
import { t } from '@/lib/i18n/t';

const PREVIEW_COUNT = 4;
const NAME_LIMIT = 40;

const typeOf = (value: string): SettingsCategoryType => (value === 'expense' ? 'expense' : 'income');
const typeLabel = (type: SettingsCategoryType) => (type === 'expense' ? t('physio.settings_categories_tab.expense') : t('physio.settings_categories_tab.income'));

export function CategoriesPanel() {
  const [type, setType] = useState<SettingsCategoryType>('income');
  const [newType, setNewType] = useState<SettingsCategoryType>('income');
  const [showLocked, setShowLocked] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<SettingsCategory | null>(null);
  const categories = useSettingsCategories(type);
  const rows = categories.data ?? [];
  const custom = rows.filter((row) => !row.isSystem);
  const system = rows.filter((row) => row.isSystem);
  const overflow = system.slice(PREVIEW_COUNT);
  const form = useFormModal(useSaveCategory(newType), {
    empty: () => ({ name: '' }),
    variables: (fields, category: SettingsCategory | null) => ({ id: category?.id ?? '', name: fields.name }),
  });
  const remove = useDeleteCategory();
  const editing = form.target !== null;

  const openAdd = () => {
    setNewType(type);
    form.openWith();
  };
  const actionsFor = (row: SettingsCategory) => row.isSystem ? <Text as="span" tone="muted" weight="medium">{t('physio.settings_categories_tab.locked')}</Text> : (
    <RowActions
      label=""
      variant="outlined"
      nameSeparator=""
      primary={{ label: t('physio.settings_categories_tab.edit_category'), title: t('physio.settings_categories_tab.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => form.openWith({ name: row.name }, row) }}
      secondary={{
        label: t('physio.settings_categories_tab.delete_category'),
        title: row.transactionCount > 0 ? t('physio.settings_categories_tab.cannot_delete') : t('physio.settings_categories_tab.delete_2'),
        icon: <Icon icon={Trash2Icon} />,
        tone: 'danger',
        disabled: row.transactionCount > 0,
        onSelect: () => setPendingDelete(row),
      }}
    />
  );

  return (
    <section className="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card px-6 py-5">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h2 className="text-sm font-semibold text-foreground">{t('physio.settings_categories_tab.categories')}</h2>
          <p className="mt-1 text-small leading-[1.45] text-muted-foreground">{t('physio.settings_categories_tab.manage_income_and_expense_categories_used_in')}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
            <Popover
              align="end"
              width="sm"
              label={t('physio.settings_categories_tab.filter_title')}
              trigger={<FilterMenuButton title={t('physio.settings_categories_tab.filter_title')} aria-label={t('physio.settings_categories_tab.filter_title')}>{typeLabel(type)}</FilterMenuButton>}
            >
              {(close) => (
                <Field id="category-type-filter" label={t('physio.settings_categories_tab.type')}>
                  <Select id="category-type-filter" aria-label={t('physio.settings_categories_tab.filter_categories_by_type')} value={type} onChange={(event) => { setType(typeOf(event.target.value)); setShowLocked(false); close(); }}>
                    <option value="income">{t('physio.settings_categories_tab.income')}</option>
                    <option value="expense">{t('physio.settings_categories_tab.expense')}</option>
                  </Select>
                </Field>
              )}
            </Popover>
            <Button variant="secondary" size="section" type="button" icon={<Icon icon={PlusIcon} />} onClick={openAdd}>
              {t('physio.settings_categories_tab.add_category')}
            </Button>
        </div>
      </div>
      {categories.isError && !categories.data ? (
        <ErrorState size="compact" onRetry={() => void categories.refetch()} retrying={categories.isFetching} />
      ) : (
        <DataTable
          columns={categoryColumns(type, actionsFor)}
          rows={[...custom, ...system.slice(0, PREVIEW_COUNT), ...(showLocked ? overflow : [])]}
          loading={categories.isPending}
          refetching={categories.isFetching && !categories.isPending}
          rowKey={(row) => row.id}
          mobileBelow="lg"
          mobile={(row) => (
            <LabelledRowCard
              fields={[
                { label: t('physio.settings_categories_tab.name'), value: <NameCell row={row} /> },
                { label: t('physio.settings_categories_tab.type'), value: <TypePill type={type} /> },
                { label: t('physio.settings_categories_tab.source'), value: <SourcePill row={row} /> },
                { label: t('physio.settings_categories_tab.transactions'), value: row.transactionCount.toLocaleString() },
              ]}
              actions={actionsFor(row)}
            />
          )}
          empty={<EmptyState title={t('physio.settings_categories_tab.empty_title')} description={t('physio.settings_categories_tab.empty_description')} icon={TagIcon} size="compact" />}
        />
      )}
      {overflow.length > 0 ? (
        <div className="flex w-full">
          <Button variant="ghost" size="sm" type="button" aria-expanded={showLocked} onClick={() => setShowLocked((current) => !current)}>
            {showLocked ? t('physio.settings_categories_tab.show_less') : t('physio.settings_categories_tab.show_all_more', { length: overflow.length })}
          </Button>
        </div>
      ) : null}
      <FormModal
        title={t('physio.settings_categories_tab.modal_title')}
        subtitle={t('physio.settings_categories_tab.modal_subtitle')}
        dialogId="category-form"
        submitLabel={editing ? t('physio.settings_categories_tab.save_changes') : t('physio.settings_categories_tab.add_category')}
        busyLabel={t('physio.settings_categories_tab.saving')}
        {...form.modal}
      >
        <SectionLabel as="p" variant="page">{editing ? t('physio.settings_categories_tab.edit_category') : t('physio.settings_categories_tab.add_category')}</SectionLabel>
        {editing ? (
          <Stack gap="2">
            <Text weight="medium">{t('physio.settings_categories_tab.type')}</Text>
            <div className="flex"><TypePill type={type} /></div>
          </Stack>
        ) : (
          <Field id="category-type" label={t('physio.settings_categories_tab.type')} required>
            <Select id="category-type" required value={newType} onChange={(event) => setNewType(typeOf(event.target.value))}>
              <option value="income">{t('physio.settings_categories_tab.income')}</option>
              <option value="expense">{t('physio.settings_categories_tab.expense')}</option>
            </Select>
          </Field>
        )}
        <Field id="category-name" label={t('physio.settings_categories_tab.name')} required error={form.errors.name}>
          <Input id="category-name" required maxLength={100} placeholder={t('physio.settings_categories_tab.name_placeholder')} value={form.fields.name} onChange={(event) => form.set({ name: event.target.value })} />
        </Field>
      </FormModal>
      <ConfirmModal
        title={t('physio.settings_categories_tab.delete_title')}
        variant="alert"
        dialogId="category-delete"
        open={pendingDelete !== null}
        onClose={() => setPendingDelete(null)}
        onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, { onSuccess: () => setPendingDelete(null) })}
        confirmLabel={t('physio.settings_categories_tab.delete_2')}
        busy={remove.isPending}
        busyLabel={t('physio.settings_categories_tab.deleting')}
      >
        <Text>{t('physio.settings_categories_tab.delete_confirm_before')}<Text as="strong" weight="semibold">{pendingDelete?.name}</Text>{t('physio.settings_categories_tab.delete_confirm_after')}</Text>
      </ConfirmModal>
    </section>
  );
}

function NameCell({ row }: { row: SettingsCategory }) {
  const long = row.name.length > NAME_LIMIT;

  return <Text as="span" weight="medium" title={long ? row.name : undefined}>{long ? `${row.name.slice(0, NAME_LIMIT)}…` : row.name}</Text>;
}

function TypePill({ type }: { type: SettingsCategoryType }) {
  return <Badge tone={type === 'expense' ? 'danger' : 'success'}>{typeLabel(type)}</Badge>;
}

function SourcePill({ row }: { row: SettingsCategory }) {
  return row.isSystem
    ? <Badge tone="neutral">{t('physio.settings_categories_tab.system')}</Badge>
    : <Badge tone="primary">{t('physio.settings_categories_tab.custom')}</Badge>;
}

function categoryColumns(type: SettingsCategoryType, actionsFor: (row: SettingsCategory) => ReactNode): DataTableColumn<SettingsCategory>[] {
  return [
    { key: 'name', header: t('physio.settings_categories_tab.name'), render: (row) => <NameCell row={row} /> },
    { key: 'type', header: t('physio.settings_categories_tab.type'), render: () => <TypePill type={type} /> },
    { key: 'source', header: t('physio.settings_categories_tab.source'), render: (row) => <SourcePill row={row} /> },
    { key: 'transactions', header: t('physio.settings_categories_tab.transactions'), align: 'end', render: (row) => row.transactionCount.toLocaleString() },
    { key: 'actions', header: t('physio.settings_categories_tab.actions'), align: 'end', render: actionsFor },
  ];
}
