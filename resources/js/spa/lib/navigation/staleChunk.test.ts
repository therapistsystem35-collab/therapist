import { describe, expect, it, vi } from 'vitest';
import { isChunkLoadError, reloadForNewDeploy } from './staleChunk';

function memoryStorage(): Pick<Storage, 'getItem' | 'setItem'> {
  const values = new Map<string, string>();

  return {
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => void values.set(key, value),
  };
}

describe('staleChunk', () => {
  it('recognises the browsers’ failed dynamic import messages', () => {
    expect(isChunkLoadError(new TypeError('Failed to fetch dynamically imported module: https://x/build/assets/Page-abc.js'))).toBe(true);
    expect(isChunkLoadError(new TypeError('error loading dynamically imported module'))).toBe(true);
    expect(isChunkLoadError(new TypeError('Importing a module script failed.'))).toBe(true);
    expect(isChunkLoadError(new Error('Unable to preload CSS for /build/assets/app.css'))).toBe(true);
    expect(isChunkLoadError(new Error('Cannot read properties of undefined'))).toBe(false);
    expect(isChunkLoadError('Failed to fetch dynamically imported module')).toBe(false);
  });

  it('reloads once, then lets a repeat failure inside the window through', () => {
    const storage = memoryStorage();
    const reload = vi.fn();

    expect(reloadForNewDeploy(storage, 100_000, reload)).toBe(true);
    expect(reloadForNewDeploy(storage, 105_000, reload)).toBe(false);
    expect(reload).toHaveBeenCalledTimes(1);

    expect(reloadForNewDeploy(storage, 111_000, reload)).toBe(true);
    expect(reload).toHaveBeenCalledTimes(2);
  });

  it('does not reload when storage is blocked, since it could not stop a loop', () => {
    const reload = vi.fn();
    const blocked = {
      getItem: () => {
        throw new DOMException('denied', 'SecurityError');
      },
      setItem: () => undefined,
    };

    expect(reloadForNewDeploy(blocked, 100_000, reload)).toBe(false);
    expect(reload).not.toHaveBeenCalled();
  });
});
