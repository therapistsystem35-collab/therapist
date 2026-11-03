import { clsx, type ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/** The app's own theme steps (tokens.css), so `text-label` merges as a font size, not a color. */
const twMerge = extendTailwindMerge({
  extend: {
    theme: {
      text: ['control', 'label', 'error'],
      radius: ['control', 'card'],
      shadow: ['control', 'card', 'overlay', 'focus'],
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
