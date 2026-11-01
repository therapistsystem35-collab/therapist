import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/**
 * cn() — class merging used by laralcn ports.
 * Blade laralcn components call TailwindMerge::merge(base, variant, size, $attributes['class']);
 * keep the same argument order so conflicting utilities resolve the same way.
 */
export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
