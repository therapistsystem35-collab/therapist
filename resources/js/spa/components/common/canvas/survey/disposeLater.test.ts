import { describe, expect, it, vi } from 'vitest';
import { disposeLater } from './disposeLater';

const tick = () => new Promise((resolve) => setTimeout(resolve, 5));

describe('disposeLater', () => {
  it('survives the StrictMode cleanup and re-run on mount', async () => {
    const model = { dispose: vi.fn() };

    const cleanup = disposeLater(model);
    cleanup();
    disposeLater(model);
    await tick();

    expect(model.dispose).not.toHaveBeenCalled();
  });

  it('disposes once after a real unmount', async () => {
    const model = { dispose: vi.fn() };

    disposeLater(model)();
    const cleanup = disposeLater(model);
    cleanup();
    await tick();

    expect(model.dispose).toHaveBeenCalledTimes(1);
  });

  it('disposes the old model when a new one replaces it', async () => {
    const old = { dispose: vi.fn() };
    const next = { dispose: vi.fn() };

    disposeLater(old)();
    disposeLater(next);
    await tick();

    expect(old.dispose).toHaveBeenCalledTimes(1);
    expect(next.dispose).not.toHaveBeenCalled();
  });
});
