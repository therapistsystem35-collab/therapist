import { apiDelete, apiGet, apiPatch, apiPost } from '../api/client';

export type TransactionCategory = {
    id: string;
    name: string;
    is_system: boolean;
    transaction_count: number;
};

export async function fetchTransactionCategories(
    type: 'income' | 'expense' = 'income',
): Promise<TransactionCategory[]> {
    const response = await apiGet<{ data: TransactionCategory[] }>(
        `/api/physio/transaction-categories?type=${type}`,
    );

    return response.data;
}

export async function createTransactionCategory(payload: {
    name: string;
    type: 'income' | 'expense';
}): Promise<TransactionCategory> {
    const response = await apiPost<{ data: TransactionCategory }>(
        '/api/physio/transaction-categories',
        payload,
    );

    return response.data;
}

export async function updateTransactionCategory(
    id: string,
    name: string,
): Promise<TransactionCategory> {
    const response = await apiPatch<{ data: TransactionCategory }>(
        `/api/physio/transaction-categories/${id}`,
        { name },
    );

    return response.data;
}

export async function deleteTransactionCategory(id: string): Promise<void> {
    await apiDelete(`/api/physio/transaction-categories/${id}`);
}
