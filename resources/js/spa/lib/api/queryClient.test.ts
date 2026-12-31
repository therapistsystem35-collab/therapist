import { AxiosError, AxiosHeaders, type AxiosResponse } from 'axios';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createQueryClient, DEFAULT_STALE_TIME_MS } from './queryClient';
import { queryKeys } from './queryKeys';

const toast = vi.hoisted(() => vi.fn());
vi.mock('../toast/toast', () => ({ toast }));

function httpError(status: number, message = ''): AxiosError {
  const response = { status, statusText: '', headers: {}, config: { headers: new AxiosHeaders() }, data: { message } } as AxiosResponse;

  return new AxiosError(`HTTP ${status}`, 'ERR_BAD_RESPONSE', undefined, undefined, response);
}

async function runMutation(client: ReturnType<typeof createQueryClient>, error: unknown, onError?: () => void): Promise<void> {
  const mutation = client.getMutationCache().build(client, {
    mutationFn: async () => {
      throw error;
    },
    onError,
  });

  await mutation.execute(undefined).catch(() => undefined);
}

describe('createQueryClient', () => {
  beforeEach(() => toast.mockClear());

  it('toasts once when a query fails with nothing on screen', async () => {
    const client = createQueryClient();

    await client.fetchQuery({ queryKey: ['first'], queryFn: async () => Promise.reject(httpError(403)) }).catch(() => undefined);

    expect(toast).toHaveBeenCalledTimes(1);
    expect(toast).toHaveBeenCalledWith(expect.objectContaining({ id: 'tl-query-error', status: 'danger', title: expect.stringContaining('load') }));
  });

  it('stays quiet when a background refetch fails over data already shown', async () => {
    const client = createQueryClient();
    client.setQueryData(['shown'], 3);

    await client.fetchQuery({ queryKey: ['shown'], queryFn: async () => Promise.reject(httpError(403)), staleTime: 0 }).catch(() => undefined);

    expect(toast).not.toHaveBeenCalled();
  });

  it('does not retry a 4xx query', async () => {
    const client = createQueryClient();
    const queryFn = vi.fn(async () => Promise.reject(httpError(404)));

    await client.fetchQuery({ queryKey: ['missing'], queryFn, retry: client.getDefaultOptions().queries?.retry }).catch(() => undefined);

    expect(queryFn).toHaveBeenCalledTimes(1);
  });

  it('toasts the server message for a mutation without onError', async () => {
    await runMutation(createQueryClient(), httpError(500, 'Storage is full.'));

    expect(toast).toHaveBeenCalledWith(expect.objectContaining({ id: 'tl-mutation-error', title: 'Storage is full.', status: 'danger' }));
  });

  it('leaves mutations with their own onError, and session errors, alone', async () => {
    const client = createQueryClient();
    const own = vi.fn();

    await runMutation(client, httpError(500), own);
    await runMutation(client, httpError(401));

    expect(own).toHaveBeenCalledTimes(1);
    expect(toast).not.toHaveBeenCalled();
  });

  it('keeps fetched data fresh for 30 seconds by default', () => {
    const client = createQueryClient();

    expect(DEFAULT_STALE_TIME_MS).toBe(30_000);
    expect(client.getDefaultOptions().queries?.staleTime).toBe(30_000);
    expect(client.defaultQueryOptions({ queryKey: ['physio', 'patients'] }).staleTime).toBe(30_000);
  });

  it('leaves the frozen Leads and WhatsApp Messages pages always stale', () => {
    const client = createQueryClient();
    const leads = queryKeys.admin.leads({} as Parameters<typeof queryKeys.admin.leads>[0]);

    expect(client.defaultQueryOptions({ queryKey: leads }).staleTime).toBe(0);
    expect(client.defaultQueryOptions({ queryKey: queryKeys.admin.whatsappMessage('abc') }).staleTime).toBe(0);
  });
});
