import { toast as sonner } from 'sonner';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { clientToast, toast } from './toast';

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), warning: vi.fn(), info: vi.fn() } }));

beforeEach(() => {
  vi.clearAllMocks();
});

afterEach(() => {
  vi.useRealTimers();
});

describe('toast', () => {
  it('shows a success for 4 s by default and returns its id', () => {
    const id = toast({ title: 'Saved' });

    expect(id).toMatch(/^tl-toast-/);
    expect(sonner.success).toHaveBeenCalledWith('Saved', { id, description: undefined, duration: 4000 });
  });

  it('keeps each tone up for its own time: success and info 4 s, warning 6 s, error 8 s', () => {
    toast({ title: 'Saved', status: 'success' });
    toast({ title: 'Note', status: 'info' });
    toast({ title: 'Careful', status: 'warning' });
    toast({ title: 'Failed', status: 'danger' });
    toast({ title: 'Plain', tone: 'neutral' });

    expect(sonner.success).toHaveBeenCalledWith('Saved', expect.objectContaining({ duration: 4000 }));
    expect(sonner.info).toHaveBeenCalledWith('Note', expect.objectContaining({ duration: 4000 }));
    expect(sonner.warning).toHaveBeenCalledWith('Careful', expect.objectContaining({ duration: 6000 }));
    expect(sonner.error).toHaveBeenCalledWith('Failed', expect.objectContaining({ duration: 8000 }));
    expect(sonner.info).toHaveBeenCalledWith('Plain', expect.objectContaining({ duration: 4000 }));
  });

  it('lets an explicit duration win over the tone default', () => {
    toast({ title: 'Failed', status: 'danger', duration: 2500 });
    toast({ title: 'Saved', duration: 10_000 });

    expect(sonner.error).toHaveBeenCalledWith('Failed', expect.objectContaining({ duration: 2500 }));
    expect(sonner.success).toHaveBeenCalledWith('Saved', expect.objectContaining({ duration: 10_000 }));
  });

  it('maps each status, and a tone wins over the status', () => {
    toast({ title: 'Failed', status: 'danger' });
    toast({ title: 'Careful', status: 'warning' });
    toast({ title: 'Heads up', status: 'danger', tone: 'neutral' });

    expect(sonner.error).toHaveBeenCalledWith('Failed', expect.any(Object));
    expect(sonner.warning).toHaveBeenCalledWith('Careful', expect.any(Object));
    expect(sonner.info).toHaveBeenCalledWith('Heads up', expect.any(Object));
    expect(sonner.error).toHaveBeenCalledTimes(1);
  });

  it('keeps a fixed id, and prefers the description over the body', () => {
    expect(toast({ id: 'export', title: 'Export', body: 'Body', description: 'Description', duration: 1000 })).toBe('export');
    expect(sonner.success).toHaveBeenCalledWith('Export', { id: 'export', description: 'Description', duration: 1000 });

    toast({ id: 'export', title: 'Export', body: 'Body' });
    expect(sonner.success).toHaveBeenLastCalledWith('Export', { id: 'export', description: 'Body', duration: 4000 });
  });
});

describe('clientToast', () => {
  it('shows the same text once within 2 s, then again after', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-11-07T10:00:00Z'));
    clientToast('New message', 'From Rana');
    vi.setSystemTime(new Date('2026-11-07T10:00:01Z'));
    clientToast('New message', 'From Rana');
    expect(sonner.success).toHaveBeenCalledTimes(1);

    vi.setSystemTime(new Date('2026-11-07T10:00:03Z'));
    clientToast('New message', 'From Rana');
    expect(sonner.success).toHaveBeenCalledTimes(2);
  });

  it('shows a pending one as a warning for 8 s, with a fallback title', () => {
    clientToast('', 'Your export is being prepared', 'pending');

    expect(sonner.warning).toHaveBeenCalledWith('New notification', expect.objectContaining({ description: 'Your export is being prepared', duration: 8000 }));
  });
});
