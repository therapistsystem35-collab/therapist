import { useCallback, useEffect, useRef, useState } from 'react';

/** How long a search box waits after the last key before it queries. */
export const SEARCH_DEBOUNCE_MS = 300;

/**
 * `value` once it has stopped changing for `SEARCH_DEBOUNCE_MS`. `onSettle` runs in the same batch
 * whenever the settled value changes (e.g. to go back to page 1). `settleNow` skips the wait, for a
 * "clear filters" button.
 */
export function useDebouncedValue<T>(value: T, onSettle?: (next: T) => void): [T, (next: T) => void] {
  const [settled, setSettled] = useState(value);
  const onSettleRef = useRef(onSettle);
  useEffect(() => {
    onSettleRef.current = onSettle;
  });

  useEffect(() => {
    if (Object.is(value, settled)) return undefined;
    const timer = window.setTimeout(() => {
      setSettled(value);
      onSettleRef.current?.(value);
    }, SEARCH_DEBOUNCE_MS);
    return () => window.clearTimeout(timer);
  }, [value, settled]);

  const settleNow = useCallback((next: T) => setSettled(next), []);

  return [settled, settleNow];
}
