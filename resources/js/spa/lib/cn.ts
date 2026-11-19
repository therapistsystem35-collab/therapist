import { clsx, type ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/** The app's own theme steps (tokens.css), so `text-label` merges as a font size, not a color. */
const twMerge = extendTailwindMerge({
  extend: {
    theme: {
      text: ['label', 'error', 'page-title', 'section-title'],
      shadow: ['card', 'overlay', 'focus', 'modal', 'chevron'],
      radius: ['modal'],
      spacing: ['page-gutter'],
      container: ['content'],
    },
  },
});

/**
 * cn() — class merging. Pass base, variant, size, then the caller's className, in that order,
 * so later utilities win conflicts.
 */
export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
