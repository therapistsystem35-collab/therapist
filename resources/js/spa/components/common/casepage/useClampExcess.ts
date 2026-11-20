import { useLayoutEffect, useState, type RefObject } from 'react';
import { CASE_CLAMP_LINES, CASE_CLAMP_MIN_HIDDEN } from './caseReading';

/**
 * True when the element's full content is at least `lines + minHidden` lines tall, so clamping it to `lines` hides
 * `minHidden` lines or more. Measured on the full height (`scrollHeight`), so open and collapsed give the same answer.
 * `watch` re-measures when the text changes; a resize does too.
 */
export function useClampExcess(ref: RefObject<HTMLElement | null>, watch: string, lines = CASE_CLAMP_LINES, minHidden = CASE_CLAMP_MIN_HIDDEN): boolean {
  const [clamped, setClamped] = useState(false);

  useLayoutEffect(() => {
    const element = ref.current;
    if (element === null) {
      return undefined;
    }
    const measure = () => {
      const computed = getComputedStyle(element);
      let lineHeight = parseFloat(computed.lineHeight);
      if (!Number.isFinite(lineHeight)) {
        lineHeight = parseFloat(computed.fontSize) * 1.6;
      }
      if (!Number.isFinite(lineHeight) || lineHeight <= 0) {
        lineHeight = 24;
      }
      setClamped(element.scrollHeight + 1 >= (lines + minHidden) * lineHeight);
    };
    measure();
    if (typeof ResizeObserver === 'undefined') {
      return undefined;
    }
    const observer = new ResizeObserver(measure);
    observer.observe(element);

    return () => observer.disconnect();
  }, [ref, watch, lines, minHidden]);

  return clamped;
}
