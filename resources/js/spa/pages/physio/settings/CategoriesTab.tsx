import { useState } from 'react';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { Icon, Trash2Icon } from '@/components/common/icons';
import { RowActions } from '@/components/common/RowActions';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Text } from '@/components/common/Text';
import { Stack } from '@/components/common/layout/layout';
import { useDeleteCategory, useSaveCategory, useSettingsCategories, type SettingsCategory, type SettingsCategoryType } from '../../../lib/api/physio/settings';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { Field } from './fields';
import { t } from '@/lib/i18n/t';

export function CategoriesPanel() {
  const [type, setType] = useState<SettingsCategoryType>('income');
  const [showLocked, setShowLocked] = useState(false);
  const [pendingDelete, setPendingDelete] = useState<SettingsCategory | null>(null);
  const categories = useSettingsCategories(type);
  const rows = categories.data ?? [];
  const custom = rows.filter((row) => !row.isSystem);
  const system = rows.filter((row) => row.isSystem);
  const preview = system.slice(0, 4);
  const overflow = system.slice(4);
  const form = useFormModal(useSaveCategory(type), {
    empty: () => ({ name: '' }),
    variables: (fields, category: SettingsCategory | null) => ({ id: category?.id ?? '', name: fields.name }),
  });
  const remove = useDeleteCategory();
  const columns = categoryColumns(
    type,
    (row) => form.openWith({ name: row.name }, row),
    (row) => setPendingDelete(row),
  );

  return (
    <SettingsSection stacked title={t('physio.settings_categories_tab.categories')} description={t('physio.settings_categories_tab.manage_income_and_expense_categories_used_in')}>
      <Stack gap="4">
        <div className="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-2">
          <Select aria-label={t('physio.settings_categories_tab.filter_categories_by_type')} value={type} onChange={(event) => { setType(event.target.value === 'expense' ? 'expense' : 'income'); setShowLocked(false); }}>
            <option value="income">{t('physio.settings_categories_tab.income')}</option>
            <option value="expense">{t('physio.settings_categories_tab.expense')}</option>
          </Select>
          <Button variant="secondary" type="button" onClick={() => form.openWith()}>
            {t('physio.settings_categories_tab.add_category')}
          </Button>
        </div>
        {categories.isError && !categories.data ? (
          <ErrorState size="compact" onRetry={() => void categories.refetch()} retrying={categories.isFetching} />
        ) : (
          <DataTable
            columns={columns}
            rows={[...custom, ...preview, ...(showLocked ? overflow : [])]}
            loading={categories.isPending}
            rowKey={(row) => row.id}
          />
        )}
        {overflow.length > 0 && (
          <div className="flex w-full justify-end">
            <Button variant="secondary" type="button" onClick={() => setShowLocked((current) => !current)}>{showLocked ? t('physio.settings_categories_tab.show_fewer') : t('physio.settings_categories_tab.show_length_more', { length: overflow.length })}</Button>
          </div>
        )}
      <FormModal
        title={form.target ? t('physio.settings_categories_tab.edit_category') : t('physio.settings_categories_tab.add_category')}
        dialogId="category-form"
        submitLabel={t('physio.settings_categories_tab.save_category')}
        busyLabel={t('physio.settings_categories_tab.saving')}
        {...form.modal}
      >
        <Field id="category-name" label={t('physio.settings_categories_tab.name')} required error={form.errors.name}>
          <Input id="category-name" required maxLength={100} placeholder={t('physio.settings_categories_tab.name_placeholder')} value={form.fields.name} onChange={(event) => form.set({ name: event.target.value })} />
        </Field>
      </FormModal>
      <ConfirmModal title={t('physio.settings_categories_tab.delete_category')} variant="alert" dialogId="category-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete.id, { onSuccess: () => setPendingDelete(null) })} confirmLabel={t('physio.settings_categories_tab.delete_2')} busy={remove.isPending} busyLabel={t('physio.settings_categories_tab.deleting')} confirmDisabled={remove.isPending}>
        <p>{t('physio.settings_categories_tab.delete')}<strong>{pendingDelete?.name}</strong>?</p>
      </ConfirmModal>
      </Stack>
    </SettingsSection>
  );
}

function categoryColumns(type: string, onEdit: (row: SettingsCategory) => void, onDelete: (row: SettingsCategory) => void): DataTableColumn<SettingsCategory>[] {
  return [
    {
      key: 'name',
      header: t('physio.settings_categories_tab.name'),
      render: (row) => <Text as="span" title={row.name}>{row.name.length > 40 ? `${row.name.slice(0, 40)}…` : row.name}</Text>,
    },
    {
      key: 'type',
      header: t('physio.settings_categories_tab.type'),
      hideBelow: 'lg',
      render: () => (type === 'expense' ? t('physio.settings_categories_tab.expense') : t('physio.settings_categories_tab.income')),
    },
    {
      key: 'source',
      header: t('physio.settings_categories_tab.source'),
      render: (row) => <Badge tone={row.isSystem ? 'neutral' : 'success'}>{row.isSystem ? t('physio.settings_categories_tab.system') : t('physio.settings_categories_tab.custom')}</Badge>,
    },
    {
      key: 'transactions',
      header: t('physio.settings_categories_tab.transactions'),
      align: 'end',
      render: (row) => row.transactionCount.toLocaleString(),
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('physio.settings_categories_tab.actions')}</span>,
      align: 'end',
      render: (row) => row.isSystem ? <Text as="span" tone="muted">{t('physio.settings_categories_tab.locked')}</Text> : (
        <RowActions
          label={row.name}
          primary={{ label: t('physio.settings_categories_tab.edit'), onSelect: () => onEdit(row) }}
          items={[{ label: t('physio.settings_categories_tab.delete_2'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => onDelete(row) }]}
        />
      ),
    },
  ];
}
