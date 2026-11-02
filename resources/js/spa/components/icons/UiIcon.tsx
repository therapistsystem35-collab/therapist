import type { SVGProps } from 'react';
import { OUTLINE_ICONS, type IconName } from './registry';

export type IconSize = 'sm' | 'md' | 'lg';

export const ICON_SIZE_CLASS: Record<IconSize, string> = {
  sm: 'size-4',
  md: 'size-5',
  lg: 'size-8',
};

type UiIconProps = Omit<SVGProps<SVGSVGElement>, 'className' | 'style' | 'ref'> & {
  name: IconName;
  size?: IconSize;
};

/** Outline Heroicon picked by name, for icons chosen at runtime. */
export function UiIcon({ name, size = 'md', ...rest }: UiIconProps) {
  const Component = OUTLINE_ICONS[name];
  return <Component aria-hidden="true" {...rest} className={`shrink-0 ${ICON_SIZE_CLASS[size]}`} />;
}
