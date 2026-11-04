import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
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
      toast({ title: draft?.id ? 'Category updated' : 'Category added', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsCategories(type) });
    },
    onError: (error) => setError(axiosFieldErrors(error).name || axiosMessage(error)),
  });
  const remove = useMutation({
    mutationFn: async (row: Category) => api.delete(`/physio/settings/categories/${row.id}`),
    onSuccess: async () => {
      setPendingDelete(null);
      toast({ title: 'Category deleted', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settingsCategories(type) });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Cannot be deleted — this category has transactions.', status: 'danger' }),
  });

  return (
    <SettingsSection title={t('physio.settings_categories_tab.categories')} description={t('physio.settings_categories_tab.manage_income_and_expense_categories_used_in')}>
      <div className="flex flex-col gap-4">
        <div className="flex flex-wrap gap-2">
          <Select aria-label={t('physio.settings_categories_tab.filter_categories_by_type')} value={type} onChange={(event) => { setType(event.target.value === 'expense' ? 'expense' : 'income'); setShowLocked(false); }}>
            <option value="income">{t('physio.settings_categories_tab.income')}</option>
            <option value="expense">{t('physio.settings_categories_tab.expense')}</option>
          </Select>
          <Button variant="secondary" type="button" onClick={() => { setError(''); setDraft({ id: '', name: '' }); }}>
            <span>{t('physio.settings_categories_tab.add_category')}</span>
          </Button>
        </div>
          <p>{t('physio.settings_categories_tab.swipe_horizontally_to_see_all_columns')}</p>
          <div>
            <table>
              <thead><tr><th>{t('physio.settings_categories_tab.name')}</th><th>{t('physio.settings_categories_tab.type')}</th><th>{t('physio.settings_categories_tab.source')}</th><th>{t('physio.settings_categories_tab.transactions')}</th><th>{t('physio.settings_categories_tab.actions')}</th></tr></thead>
              <tbody>
                {custom.map((row) => <CategoryRow key={row.id} row={row} type={type} onEdit={() => { setError(''); setDraft({ id: row.id, name: row.name }); }} onDelete={() => setPendingDelete(row)} />)}
                {preview.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
                {showLocked && overflow.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
              </tbody>
            </table>
          </div>
          {overflow.length > 0 && <Button variant="secondary" type="button" onClick={() => setShowLocked((current) => !current)}><span>{showLocked ? 'Show fewer' : `Show ${overflow.length} more`}</span></Button>}
      <FormModal title={draft?.id ? 'Edit category' : 'Add category'} dialogId="category-form" open={draft !== null} locked={save.isPending} onClose={() => { if (!save.isPending) setDraft(null); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="category-name" label={t('physio.settings_categories_tab.name')} required error={error}>
            <Input id="category-name" required maxLength={100} value={draft?.name ?? ''} onChange={(event) => setDraft((current) => current ? { ...current, name: event.target.value } : current)} />
          </Field>
          <div><Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">{t('physio.settings_categories_tab.save_category')}</Button></div>
        </form>
      </FormModal>
      <ConfirmModal title={t('physio.settings_categories_tab.delete_category')} variant="alert" dialogId="category-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel="Delete" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending}>
        <p>{t('physio.settings_categories_tab.delete')}<strong>{pendingDelete?.name}</strong>?</p>
      </ConfirmModal>
    </div>
    </SettingsSection>
  );
}

function CategoryRow({ row, type, onEdit, onDelete }: { row: Category; type: string; onEdit?: () => void; onDelete?: () => void }) {
  const name = row.name.length > 40 ? `${row.name.slice(0, 40)}…` : row.name;
  return (
    <tr>
      <td data-label={t('physio.settings_categories_tab.name')} title={row.name}>{name}</td>
      <td data-label={t('physio.settings_categories_tab.type')}><span>{type === 'expense' ? t('physio.settings_categories_tab.expense') : t('physio.settings_categories_tab.income')}</span></td>
      <td data-label={t('physio.settings_categories_tab.source')}>{row.isSystem ? <span>{t('physio.settings_categories_tab.system')}</span> : <span>{t('physio.settings_categories_tab.custom')}</span>}</td>
      <td data-label={t('physio.settings_categories_tab.transactions')}>{row.transactionCount.toLocaleString()}</td>
      <td data-label={t('physio.settings_categories_tab.actions')}>
        {row.isSystem ? <span>{t('physio.settings_categories_tab.locked')}</span> : (
          <div>
            <Button variant="secondary" type="button" onClick={onEdit}><span>{t('physio.settings_categories_tab.edit')}</span></Button>
            <Button variant="danger" type="button" onClick={onDelete}><span>{t('physio.settings_categories_tab.delete_2')}</span></Button>
          </div>
        )}
      </td>
    </tr>
  
  );
}
