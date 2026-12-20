/*
 * A fake `window.matchMedia` for tests of width-dependent content: the queries listed match, every other one does
 * not. Returns a restore function (call it in afterEach). `window.innerWidth` is set too when given, for
 * `useIsMobile` (which reads it).
 */
export function mockMedia(matching: string[], innerWidth?: number): () => void {
  const previousMatch = window.matchMedia;
  const previousWidth = window.innerWidth;

  window.matchMedia = (query: string) =>
    ({
      matches: matching.includes(query),
      media: query,
      onchange: null,
      addEventListener() {},
      removeEventListener() {},
      addListener() {},
      removeListener() {},
      dispatchEvent: () => false,
    }) as MediaQueryList;
  if (innerWidth !== undefined) {
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: innerWidth });
  }

  return () => {
    window.matchMedia = previousMatch;
    Object.defineProperty(window, 'innerWidth', { configurable: true, writable: true, value: previousWidth });
  };
}
