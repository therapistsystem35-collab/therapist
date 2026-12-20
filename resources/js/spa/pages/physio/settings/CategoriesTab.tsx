import { useWriteLock } from '@/components/common/readOnly';
import { useState, type ReactNode } from 'react';
import { SoftButton } from '@/components/common/SoftButton';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterMenuButton } from '@/components/common/FilterMenuButton';
import { Icon, PencilIcon, PlusIcon, TagIcon, Trash2Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { ListRow } from '@/components/common/List';
import { Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Popover } from '@/components/common/Popover';
import { SectionLabel } from '@/components/common/SectionLabel';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { useDeleteCategory, useSaveCategory, useSettingsCategories, type SettingsCategory, type SettingsCategoryType } from '../../../lib/api/physio/settings';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { Field } from './fields';
import { formatNumber } from '@/lib/format';
import { t } from '@/lib/i18n/t';

const PREVIEW_COUNT = 4;

/** Give row actions a larger touch target in the mobile list. */
const ICON_BTN = 'inline-flex size-11 lg:size-8 items-center justify-center rounded-sm border bg-white transition-colors focus-visible:outline-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-45 enabled:cursor-pointer dark:bg-transparent [&_svg]:size-[0.9375rem]';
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
    onSaved: () => {
      if (form.target === null && newType !== type) {
        setType(newType);
        setShowLocked(false);
      }
    },
  });
  const remove = useDeleteCategory();
  const editing = form.target !== null;

  const openAdd = () => {
    setNewType(type);
    form.openWith();
  };
  const writeLock = useWriteLock(true);
  const actionsFor = (row: SettingsCategory) => row.isSystem ? <span className="text-xs font-medium text-muted-foreground">{t('physio.settings_categories_tab.locked')}</span> : (
    <div className="flex justify-end gap-[6px]">
      <button
        type="button"
        className={`${ICON_BTN} border-[#b5d4f4] text-[#1a6b9e] enabled:hover:border-[#a8cce0] enabled:hover:bg-[#eef5fa] enabled:hover:text-[#155a7f] dark:border-border dark:text-primary-ink`}
        title={t('physio.settings_categories_tab.edit')}
        aria-label={`${t('physio.settings_categories_tab.edit_category')} ${row.name}`}
        onClick={() => form.openWith({ name: row.name }, row)}
        {...writeLock}
      >
        <Icon icon={PencilIcon} />
      </button>
      <button
        type="button"
        className={`${ICON_BTN} border-[#fecaca] text-[#dc2626] enabled:hover:border-[#fca5a5] enabled:hover:bg-[#fef2f2] enabled:hover:text-[#b91c1c] dark:border-border dark:text-destructive`}
        title={row.transactionCount > 0 ? t('physio.settings_categories_tab.cannot_delete') : t('physio.settings_categories_tab.delete_2')}
        aria-label={`${t('physio.settings_categories_tab.delete_category')} ${row.name}`}
        onClick={() => setPendingDelete(row)}
        {...(writeLock.disabled ? writeLock : { disabled: row.transactionCount > 0 })}
      >
        <Icon icon={Trash2Icon} />
      </button>
    </div>
  );

  return (
    <section className="flex min-w-0 flex-col gap-4 rounded-2xl border border-border bg-card px-4 py-5 shadow-xs sm:px-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h2 className="text-body-lg font-semibold text-foreground">{t('physio.settings_categories_tab.categories')}</h2>
          <p className="mt-1 text-small leading-[1.45] text-muted-foreground">{t('physio.settings_categories_tab.manage_income_and_expense_categories_used_in')}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2 max-[640px]:w-full max-[640px]:flex-col max-[640px]:items-stretch [&>*]:max-[640px]:w-full">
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
            <SoftButton writes tone="info" size="compact" icon={<Icon icon={PlusIcon} />} onClick={openAdd}>
              {t('physio.settings_categories_tab.add_category')}
            </SoftButton>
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
          headerTone="caps"
          frame="flush"
          mobileBelow="lg"
          mobile={(row) => (
            <ListRow
              title={<bdi className="font-semibold [overflow-wrap:anywhere]">{row.name}</bdi>}
              meta={<span className="text-xs">{t('physio.settings_categories_tab.transactions')} · {formatNumber(row.transactionCount)}</span>}
              status={(
                <div className="flex flex-wrap gap-1.5">
                  <TypePill type={type} />
                  <SourcePill row={row} />
                </div>
              )}
              actions={actionsFor(row)}
            />
          )}
          empty={<EmptyState title={t('physio.settings_categories_tab.empty_title')} description={t('physio.settings_categories_tab.empty_description')} icon={TagIcon} size="compact" />}
        />
      )}
      {overflow.length > 0 ? (
        <div className="-mt-4 flex w-full px-3 py-2.5">
          <button type="button" className="min-h-11 text-[13px] font-semibold text-[#155a7f] hover:underline dark:text-primary-ink" aria-expanded={showLocked} onClick={() => setShowLocked((current) => !current)}>
            {showLocked ? t('physio.settings_categories_tab.show_less') : t('physio.settings_categories_tab.show_all_more', { length: overflow.length })}
          </button>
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
      <ConfirmModal writes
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

  return <span className="block max-w-56 font-medium whitespace-normal [overflow-wrap:anywhere]" title={long ? row.name : undefined}>{long ? `${row.name.slice(0, NAME_LIMIT)}…` : row.name}</span>;
}

function TypePill({ type }: { type: SettingsCategoryType }) {
  return <span className={`inline-flex rounded-full px-2.5 py-[3px] text-[11px] font-semibold tracking-[0.02em] ${type === 'expense' ? 'bg-[#fcebeb] text-[#a32d2d] dark:bg-destructive/15 dark:text-destructive' : 'bg-[#eaf3de] text-[#3b6d11] dark:bg-success-pill dark:text-success-pill-foreground'}`}>{typeLabel(type)}</span>;
}

function SourcePill({ row }: { row: SettingsCategory }) {
  return row.isSystem
    ? <span className="inline-flex rounded-full bg-[#f3f4f6] px-2.5 py-[3px] text-[11px] font-semibold text-[#4b5563] dark:bg-muted dark:text-muted-foreground">{t('physio.settings_categories_tab.system')}</span>
    : <span className="inline-flex rounded-full bg-[#e8f2f8] px-2.5 py-[3px] text-[11px] font-semibold text-[#155a7f] dark:bg-primary-soft dark:text-primary-ink">{t('physio.settings_categories_tab.custom')}</span>;
}

function categoryColumns(type: SettingsCategoryType, actionsFor: (row: SettingsCategory) => ReactNode): DataTableColumn<SettingsCategory>[] {
  return [
    { key: 'name', header: t('physio.settings_categories_tab.name'), render: (row) => <NameCell row={row} /> },
    { key: 'type', header: t('physio.settings_categories_tab.type'), render: () => <TypePill type={type} /> },
    { key: 'source', header: t('physio.settings_categories_tab.source'), render: (row) => <SourcePill row={row} /> },
    { key: 'transactions', header: t('physio.settings_categories_tab.transactions'), align: 'end', render: (row) => formatNumber(row.transactionCount) },
    { key: 'actions', header: t('physio.settings_categories_tab.actions'), align: 'end', render: actionsFor },
  ];
}
