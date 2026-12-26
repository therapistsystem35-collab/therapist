// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AxiosError, AxiosHeaders, type AxiosResponse } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useApiMutation } from '../api/mutation';
import { toast } from '../toast/toast';
import { useFormModal, type FormModalState } from './useFormModal';

vi.mock('../toast/toast', () => ({ toast: vi.fn() }));

type Fields = { name: string };
type Target = { id: string };
type Sent = { id: string | null; name: string };

function invalid(): AxiosError {
  const response = {
    status: 422,
    statusText: '',
    headers: {},
    config: { headers: new AxiosHeaders() },
    data: { message: 'The name field is required.', errors: { name: ['The name field is required.'] } },
  } as AxiosResponse;

  return new AxiosError('HTTP 422', 'ERR_BAD_RESPONSE', undefined, undefined, response);
}

let root: Root;
let container: HTMLElement;
let form: FormModalState<Fields, Target>;
let send: ReturnType<typeof vi.fn<(sent: Sent) => Promise<string>>>;
let saved: ReturnType<typeof vi.fn<(data: string) => void>>;

function Harness({ report }: { report: (state: FormModalState<Fields, Target>) => void }) {
  const save = useApiMutation({ mutationFn: send, success: 'Saved', failure: 'Not saved', form: true });
  report(useFormModal(save, {
    empty: () => ({ name: '' }),
    variables: (fields, target: Target | null) => ({ id: target?.id ?? null, ...fields }),
    onSaved: saved,
  }));

  return null;
}

/** Runs a step and lets TanStack Query deliver its updates (it notifies on a timer). */
async function run(step: () => void): Promise<void> {
  await act(async () => {
    step();
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
}

beforeEach(async () => {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  send = vi.fn<(sent: Sent) => Promise<string>>();
  saved = vi.fn<(data: string) => void>();
  container = document.createElement('div');
  root = createRoot(container);
  const client = new QueryClient({ defaultOptions: { mutations: { retry: false } } });
  await run(() => root.render(<QueryClientProvider client={client}><Harness report={(state) => { form = state; }} /></QueryClientProvider>));
});

afterEach(() => {
  root.unmount();
});

describe('useFormModal', () => {
  it('opens with the given fields and the record being edited', async () => {
    await run(() => form.openWith({ name: 'Basic' }, { id: 'p1' }));

    expect(form.open).toBe(true);
    expect(form.fields).toEqual({ name: 'Basic' });
    expect(form.target).toEqual({ id: 'p1' });
    expect(form.modal).toMatchObject({ open: true, busy: false, locked: false });
  });

  it('sends the fields with the target and closes after a save', async () => {
    send.mockResolvedValue('ok');
    await run(() => form.openWith({ name: 'Basic' }, { id: 'p1' }));
    await run(() => form.set({ name: 'Pro' }));
    await run(() => form.submit());

    expect(send.mock.calls[0]?.[0]).toEqual({ id: 'p1', name: 'Pro' });
    expect(form.open).toBe(false);
    expect(saved).toHaveBeenCalledWith('ok');
  });

  it('keeps the modal open with the typed values and the field errors after a 422', async () => {
    send.mockRejectedValue(invalid());
    await run(() => form.openWith());
    await run(() => form.set({ name: 'x' }));
    await run(() => form.submit());

    expect(form.open).toBe(true);
    expect(form.fields).toEqual({ name: 'x' });
    expect(form.errors).toEqual({ name: 'The name field is required.' });
    expect(saved).not.toHaveBeenCalled();
  });

  it('opens a new form empty and without the last attempt errors', async () => {
    send.mockRejectedValue(invalid());
    await run(() => form.openWith({ name: 'x' }, { id: 'p1' }));
    await run(() => form.submit());
    await run(() => form.close());
    await run(() => form.openWith());

    expect(form.fields).toEqual({ name: '' });
    expect(form.target).toBeNull();
    expect(form.errors).toEqual({});
  });

  it('runs the callbacks of one submitWith attempt', async () => {
    const failed = vi.fn();
    const succeeded = vi.fn();
    send.mockRejectedValueOnce(invalid()).mockResolvedValueOnce('ok');
    await run(() => form.openWith());
    await run(() => form.submitWith({ onSuccess: succeeded, onError: failed }));

    expect(failed).toHaveBeenCalledTimes(1);
    expect(succeeded).not.toHaveBeenCalled();
    expect(form.open).toBe(true);

    await run(() => form.submitWith({ onSuccess: succeeded, onError: failed }));

    expect(succeeded).toHaveBeenCalledTimes(1);
    expect(failed).toHaveBeenCalledTimes(1);
    expect(form.open).toBe(false);
    expect(saved).toHaveBeenCalledWith('ok');
  });

  it('sends one request and shows one toast when submit is called twice in the same frame', async () => {
    send.mockResolvedValue('ok');
    vi.mocked(toast).mockClear();
    await run(() => form.openWith({ name: 'Basic' }));
    await run(() => {
      form.submit();
      form.submit();
    });

    expect(send).toHaveBeenCalledTimes(1);
    expect(toast).toHaveBeenCalledTimes(1);
    expect(saved).toHaveBeenCalledTimes(1);
    expect(form.open).toBe(false);
  });

  it('lets the next attempt through after a failed one', async () => {
    send.mockRejectedValueOnce(invalid()).mockResolvedValueOnce('ok');
    await run(() => form.openWith({ name: 'x' }));
    await run(() => form.submit());
    await run(() => form.submit());

    expect(send).toHaveBeenCalledTimes(2);
    expect(form.open).toBe(false);
  });

  it('stays open while a save is running', async () => {
    send.mockReturnValue(new Promise<string>(() => {}));
    await run(() => form.openWith());
    await run(() => form.submit());
    await run(() => form.close());

    expect(form.pending).toBe(true);
    expect(form.open).toBe(true);
    expect(form.modal).toMatchObject({ busy: true, locked: true });
  });
});
