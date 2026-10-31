import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Alert, Button, TextField } from '../ui';
import { ApiError } from '../../lib/api/errors';
import {
    createTransactionCategory,
    deleteTransactionCategory,
    fetchTransactionCategories,
    updateTransactionCategory,
} from '../../lib/physio/categoriesApi';

export function TransactionCategoriesSection() {
    const queryClient = useQueryClient();
    const [name, setName] = useState('');
    const [type, setType] = useState<'income' | 'expense'>('income');
    const [editingId, setEditingId] = useState<string | null>(null);
    const [editName, setEditName] = useState('');

    const query = useQuery({
        queryKey: ['physio', 'transaction-categories', type],
        queryFn: () => fetchTransactionCategories(type),
    });

    const createMutation = useMutation({
        mutationFn: () => createTransactionCategory({ name, type }),
        onSuccess: () => {
            setName('');
            void queryClient.invalidateQueries({ queryKey: ['physio', 'transaction-categories'] });
        },
    });

    const updateMutation = useMutation({
        mutationFn: () => updateTransactionCategory(editingId!, editName),
        onSuccess: () => {
            setEditingId(null);
            void queryClient.invalidateQueries({ queryKey: ['physio', 'transaction-categories'] });
        },
    });

    const deleteMutation = useMutation({
        mutationFn: (id: string) => deleteTransactionCategory(id),
        onSuccess: () =>
            void queryClient.invalidateQueries({ queryKey: ['physio', 'transaction-categories'] }),
    });

    return (
        <section className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-sm font-semibold text-tl-text">Custom categories</h2>
                <div className="flex gap-2 text-sm">
                    <button
                        type="button"
                        className={type === 'income' ? 'font-semibold text-tl-accent' : 'text-tl-muted'}
                        onClick={() => setType('income')}
                    >
                        Income
                    </button>
                    <button
                        type="button"
                        className={type === 'expense' ? 'font-semibold text-tl-accent' : 'text-tl-muted'}
                        onClick={() => setType('expense')}
                    >
                        Expense
                    </button>
                </div>
            </div>

            {query.error instanceof ApiError ? (
                <Alert tone="danger" title="Could not load categories">
                    {query.error.message}
                </Alert>
            ) : null}

            <ul className="space-y-2">
                {(query.data ?? []).map((category) => (
                    <li
                        key={category.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-tl-md border border-tl-border px-3 py-2"
                    >
                        {editingId === category.id ? (
                            <form
                                className="flex flex-1 flex-wrap items-end gap-2"
                                onSubmit={(event: FormEvent) => {
                                    event.preventDefault();
                                    updateMutation.mutate();
                                }}
                            >
                                <TextField
                                    label="Name"
                                    name="edit_name"
                                    value={editName}
                                    onChange={(e) => setEditName(e.target.value)}
                                    required
                                />
                                <Button type="submit" busy={updateMutation.isPending}>
                                    Save
                                </Button>
                                <Button type="button" variant="secondary" onClick={() => setEditingId(null)}>
                                    Cancel
                                </Button>
                            </form>
                        ) : (
                            <>
                                <div>
                                    <p className="font-medium text-tl-text">{category.name}</p>
                                    <p className="text-xs text-tl-muted">
                                        {category.is_system ? 'System' : 'Custom'} · {category.transaction_count}{' '}
                                        transactions
                                    </p>
                                </div>
                                {!category.is_system ? (
                                    <div className="flex gap-2">
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            className="!px-2 !py-1 text-xs"
                                            onClick={() => {
                                                setEditingId(category.id);
                                                setEditName(category.name);
                                            }}
                                        >
                                            Edit
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="danger"
                                            className="!px-2 !py-1 text-xs"
                                            busy={deleteMutation.isPending}
                                            onClick={() => deleteMutation.mutate(category.id)}
                                        >
                                            Delete
                                        </Button>
                                    </div>
                                ) : null}
                            </>
                        )}
                    </li>
                ))}
            </ul>

            <form
                className="flex flex-wrap items-end gap-2"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    createMutation.mutate();
                }}
            >
                <TextField
                    label="New category"
                    name="category_name"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    required
                />
                <Button type="submit" busy={createMutation.isPending} busyLabel="Adding…">
                    Add category
                </Button>
            </form>
        </section>
    );
}
