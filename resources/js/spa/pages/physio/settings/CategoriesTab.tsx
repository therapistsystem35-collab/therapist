import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Input } from '../../../components/form/Input';
import { Select } from '../../../components/form/Select';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { Button } from '../../../components/ui/Button';
import { SettingsSection } from '../../../components/ui/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import { Field } from './fields';
import type { Category } from './types';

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
    <div>
      <div>
        <div>
          <div>
            <div>
              <h2>Categories</h2>
              <p>Manage income and expense categories used in transactions.</p>
            </div>
            <div>
              <Select aria-label="Filter categories by type" value={type} onChange={(event) => { setType(event.target.value === 'expense' ? 'expense' : 'income'); setShowLocked(false); }}>
                <option value="income">Income</option>
                <option value="expense">Expense</option>
              </Select>
              <Button variant="secondary" type="button" onClick={() => { setError(''); setDraft({ id: '', name: '' }); }}>
                <span>Add category</span>
              </Button>
            </div>
          </div>
          <p>Swipe horizontally to see all columns</p>
          <div>
            <table>
              <thead><tr><th>Name</th><th>Type</th><th>Source</th><th>Transactions</th><th>Actions</th></tr></thead>
              <tbody>
                {custom.map((row) => <CategoryRow key={row.id} row={row} type={type} onEdit={() => { setError(''); setDraft({ id: row.id, name: row.name }); }} onDelete={() => setPendingDelete(row)} />)}
                {preview.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
                {showLocked && overflow.map((row) => <CategoryRow key={row.id} row={row} type={type} />)}
              </tbody>
            </table>
          </div>
          {overflow.length > 0 && <Button variant="secondary" type="button" onClick={() => setShowLocked((current) => !current)}><span>{showLocked ? 'Show fewer' : `Show ${overflow.length} more`}</span></Button>}
        </div>
      </div>
      <FormModal title={draft?.id ? 'Edit category' : 'Add category'} dialogId="physio-category-form" open={draft !== null} locked={save.isPending} onClose={() => { if (!save.isPending) setDraft(null); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) save.mutate(); }}>
          <Field id="category-name" label="Name" required error={error}>
            <Input id="category-name" required maxLength={100} value={draft?.name ?? ''} onChange={(event) => setDraft((current) => current ? { ...current, name: event.target.value } : current)} />
          </Field>
          <div><Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Saving…">Save category</Button></div>
        </form>
      </FormModal>
      <ConfirmModal title="Delete category?" variant="alert" dialogId="physio-category-delete" open={pendingDelete !== null} onClose={() => { if (!remove.isPending) setPendingDelete(null); }}  onConfirm={() => pendingDelete && remove.mutate(pendingDelete)} confirmLabel="Delete" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending}>
        <p>Delete <strong>{pendingDelete?.name}</strong>?</p>
      </ConfirmModal>
    </div>
  
  );
}

function CategoryRow({ row, type, onEdit, onDelete }: { row: Category; type: string; onEdit?: () => void; onDelete?: () => void }) {
  const name = row.name.length > 40 ? `${row.name.slice(0, 40)}…` : row.name;
  return (
    <tr>
      <td data-label="Name" title={row.name}>{name}</td>
      <td data-label="Type"><span>{type === 'expense' ? 'Expense' : 'Income'}</span></td>
      <td data-label="Source">{row.isSystem ? <span>System</span> : <span>Custom</span>}</td>
      <td data-label="Transactions">{row.transactionCount.toLocaleString()}</td>
      <td data-label="Actions">
        {row.isSystem ? <span>Locked</span> : (
          <div>
            <Button variant="secondary" type="button" onClick={onEdit}><span>Edit</span></Button>
            <Button variant="danger" type="button" onClick={onDelete}><span>Delete</span></Button>
          </div>
        )}
      </td>
    </tr>
  
  );
}
