import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { ErrorState } from '@/components/common/ErrorState';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Text } from '@/components/common/Text';
import { Cluster } from '@/components/common/layout/layout';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import type { Category } from './types';
import { t } from '@/lib/i18n/t';

export function CategoriesPanel() {
  const client = useQueryClient();
  const [type, setType] = useState<'income' | 'expense'>('income');
  const [showLocked, setShowLocked] = useState(false);
  const [draft, setDraft] = useState<{ id: string; name: string } | null>(null);
  const [pendingDelete, setPendingDelete] = useState<Category | null>(null);
  const [error, setError] = useState('');
  const categories = useQuery({
    queryKey: queryKeys.physio.settingsCategories(type),
    queryFn: async () => (await api.get<{ data: { rows: Category[] } }>(`/physio/settings/categories?type=${type}`)).data.data.rows,
  });
  const rows = categories.data ?? [];
  const custom = rows.filter((row) => !row.isSystem);
  const system = rows.filter((row) => row.isSystem);
  const preview = system.slice(0, 4);
  const overflow = system.slice(4);
  const save = useMutation({
    mutationFn: async () => draft?.id
      ? api.put(`/physio/settings/categories/${draft.id}`, { name: draft.name })
      : api.post('/physio/settings/categories', { name: draft?.name ?? '', type }),
    onSuccess: async () => {
      setDraft(null);
      setError('');
      toast({ title: draft?.id ? t('physio.settings_categories_tab.category_updated') : t('physio.settings_categories_tab.category_added'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsCategories(type) });
    },
    onError: (error) => setError(axiosFieldErrors(error).name || axiosMessage(error)),
  });
  const remove = useMutation({
    mutationFn: async (row: Category) => api.delete(`/physio/settings/categories/${row.id}`),
    onSuccess: async () => {
      setPendingDelete(null);
      toast({ title: t('physio.settings_categories_tab.category_deleted'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsCategories(type) });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_categories_tab.cannot_be_deleted_this_category_has_transactions'), status: 'danger' }),
  });
  const columns = categoryColumns(
    type,
    (row) => { setError(''); setDraft({ id: row.id, name: row.name }); },
    (row) => setPendingDelete(row),
  );

  return (
    <SettingsSection title={t('physio.settings_categories_tab.categories')} description={t('physio.settings_categories_tab.manage_income_and_expense_categories_used_in')}>
      <div className="flex flex-col gap-4">
        <div className="flex flex-wrap gap-2">
          <Select aria-label={t('physio.settings_categories_tab.filter_categories_by_type')} value={type} onChange={(event) => { setType(event.target.value === 'expense' ? 'expense' : 'income'); setShowLocked(false); }}>
            <option value="income">{t('physio.settings_categories_tab.income')}</option>
            <option value="expense">{t('physio.settings_categories_tab.expense')}</option>
          </Select>
          <Button variant="secondary" type="button" onClick={() => { setError(''); setDraft({ id: '', name: '' }); }}>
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
          <Cluster>
            <Button variant="secondary" type="button" onClick={() => setShowLocked((current) => !current)}>{showLocked ? t('physio.settings_categories_tab.show_fewer') : t('physio.settings_categories_tab.show_length_more', { length: overflow.length })}</Button>
          </Cluster>
        )}
      <FormModal title={draft?.id ? t('physio.settings_categories_tab.edit_category') : t('physio.settings_categories_tab.add_category')} dialogId="category-form" open={draft !== null} locked={save.isPending} onClose={() => { if (!save.isPending) setDraft(null); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="category-name" label={t('physio.settings_categories_tab.name')} required error={error}>
            <Input id="category-name" required maxLength={100} value={draft?.name ?? ''} onChange={(event) => setDraft((current) => current ? { ...current, name: event.target.value } : current)} />
          </Field>
          <Cluster>
            <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.settings_categories_tab.saving')}>{t('physio.settings_categories_tab.save_category')}</Button>
          </Cluster>
        </form>
      </FormModal>
      <ConfirmModal title={t('physio.settings_categories_tab.delete_category')} variant="alert" dialogId="category-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel={t('physio.settings_categories_tab.delete_2')} busy={remove.isPending} busyLabel={t('physio.settings_categories_tab.deleting')} confirmDisabled={remove.isPending}>
        <p>{t('physio.settings_categories_tab.delete')}<strong>{pendingDelete?.name}</strong>?</p>
      </ConfirmModal>
    </div>
    </SettingsSection>
  );
}

function categoryColumns(type: string, onEdit: (row: Category) => void, onDelete: (row: Category) => void): DataTableColumn<Category>[] {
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
      header: t('physio.settings_categories_tab.actions'),
      align: 'end',
      render: (row) => row.isSystem ? <Text as="span" tone="muted">{t('physio.settings_categories_tab.locked')}</Text> : (
        <Cluster>
          <Button variant="secondary" size="sm" type="button" onClick={() => onEdit(row)}>{t('physio.settings_categories_tab.edit')}</Button>
          <Button variant="danger" size="sm" type="button" onClick={() => onDelete(row)}>{t('physio.settings_categories_tab.delete_2')}</Button>
        </Cluster>
      ),
    },
  ];
}
