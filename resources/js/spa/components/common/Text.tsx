import type { ReactNode } from 'react';

const TONE = {
  default: 'text-foreground',
  muted: 'text-muted-foreground',
  primary: 'text-primary',
  success: 'text-success',
  warning: 'text-warning',
  danger: 'text-destructive',
  inherit: '',
} as const;

const SIZE = {
  caption: 'text-xs',
  label: 'text-label',
  sm: 'text-sm',
  base: 'text-base',
  xl: 'text-xl',
  /** No size class: the text takes the size of its parent. */
  inherit: '',
} as const;

const WEIGHT = {
  normal: '',
  regular: 'font-normal',
  medium: 'font-medium',
  semibold: 'font-semibold',
} as const;

/** Body copy from the type tokens. Tone, size, and weight are token steps; pages never set them by class. */
export function Text({
  as: Tag = 'p',
  tone = 'default',
  size = 'sm',
  weight = 'normal',
  truncate = false,
  preWrap = false,
  clamp = false,
  strike = false,
  tabular = false,
  block = false,
  spaced = false,
  breakAll = false,
  nowrap = false,
  title,
  id,
  role,
  dir,
  children,
}: {
  as?: 'p' | 'span' | 'div' | 'strong' | 'h2' | 'h3' | 'code';
  tone?: keyof typeof TONE;
  size?: keyof typeof SIZE;
  weight?: keyof typeof WEIGHT;
  truncate?: boolean;
  preWrap?: boolean;
  /** Cut to three lines. */
  clamp?: boolean;
  /** Strike through (a price that no longer applies). */
  strike?: boolean;
  /** Equal-width digits, so a column of numbers lines up. */
  tabular?: boolean;
  /** A `span` that fills its line. */
  block?: boolean;
  /** A 4px gap above (a second line under a value). */
  spaced?: boolean;
  /** Break anywhere, for an unbroken token (an id, a key). */
  breakAll?: boolean;
  /** Keep the text on one line (a date, a status in a table cell). */
  nowrap?: boolean;
  title?: string;
  id?: string;
  role?: 'alert' | 'status';
  /** For text whose direction is fixed whatever the page language (a URL, a slug). */
  dir?: 'ltr' | 'rtl' | 'auto';
  children?: ReactNode;
}) {
  const className = [SIZE[size], TONE[tone], WEIGHT[weight], truncate ? 'truncate' : '', preWrap ? 'whitespace-pre-wrap' : '', clamp ? 'line-clamp-3' : '', strike ? 'line-through' : '', tabular ? 'tabular-nums' : '', block ? 'block' : '', spaced ? 'mt-1' : '', breakAll ? 'min-w-0 break-all' : '', nowrap ? 'whitespace-nowrap' : '']
    .filter(Boolean)
    .join(' ');

  return (
    <Tag className={className} title={title} id={id} role={role} dir={dir}>
      {children}
    </Tag>
  );
}
