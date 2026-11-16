// @vitest-environment jsdom
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { toast } from '../toast/toast';
import { useApiMutation } from './mutation';

vi.mock('../toast/toast', () => ({ toast: vi.fn() }));

type Answer = { partial: boolean; lookup?: boolean };

let root: Root;
let save: (answer: Answer) => void;
let create: (answer: Answer) => void;

function Harness({ report }: { report: (mutate: (answer: Answer) => void) => void }) {
  const mutation = useApiMutation({
    mutationFn: async (answer: Answer) => answer,
    success: (_variables, answer) => {
      if (answer.lookup) return null;
      return answer.partial ? { title: 'Saved, but the extra days failed', status: 'warning' } : 'Saved';
    },
    failure: 'Not saved',
  });
  report(mutation.mutate);
  return null;
}

function CreateHarness({ report }: { report: (mutate: (answer: Answer) => void) => void }) {
  const mutation = useApiMutation({ mutationFn: async (answer: Answer) => answer, success: 'Patient created.', toastId: 'patient-created', failure: 'Not saved' });
  report(mutation.mutate);
  return null;
}

async function run(step: () => void): Promise<void> {
  await act(async () => {
    step();
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
}

beforeEach(async () => {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  vi.mocked(toast).mockClear();
  root = createRoot(document.createElement('div'));
  await run(() =>
    root.render(
      <QueryClientProvider client={new QueryClient()}>
        <Harness report={(mutate) => { save = mutate; }} />
        <CreateHarness report={(mutate) => { create = mutate; }} />
      </QueryClientProvider>,
    ),
  );
});

afterEach(() => root.unmount());

describe('useApiMutation success toast', () => {
  it('shows one success toast for a plain save', async () => {
    await run(() => save({ partial: false }));

    expect(toast).toHaveBeenCalledTimes(1);
    expect(toast).toHaveBeenCalledWith({ title: 'Saved', status: 'success' });
  });

  it('shows one warning instead of the success toast when the answer says part of it failed', async () => {
    await run(() => save({ partial: true }));

    expect(toast).toHaveBeenCalledTimes(1);
    expect(toast).toHaveBeenCalledWith({ title: 'Saved, but the extra days failed', status: 'warning' });
  });

  it('shows no toast when the answer needs none', async () => {
    await run(() => save({ partial: false, lookup: true }));

    expect(toast).not.toHaveBeenCalled();
  });

  it('gives every success of a save with a toastId that same id, so a second one replaces the first', async () => {
    await run(() => create({ partial: false }));
    await run(() => create({ partial: false }));

    expect(toast).toHaveBeenCalledTimes(2);
    expect(vi.mocked(toast).mock.calls.map(([shown]) => shown)).toEqual([
      { title: 'Patient created.', status: 'success', id: 'patient-created' },
      { title: 'Patient created.', status: 'success', id: 'patient-created' },
    ]);
  });
});
