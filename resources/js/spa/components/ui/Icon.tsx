import type { SVGProps } from 'react';
import { UI_ICON_DEFAULT_PATH, UI_ICON_PATHS } from './iconPaths';

type IconProps = Omit<SVGProps<SVGSVGElement>, 'className' | 'style'> & {
  name?: string;
  size?: 'sm' | 'md';
};

/** Named icon. Unknown names fall back to the bell. */
export function Icon({ name = 'bell', size = 'md', ...rest }: IconProps) {
  const path = UI_ICON_PATHS[name] ?? UI_ICON_DEFAULT_PATH;
  const box = size === 'sm' ? 'size-4' : 'size-5';

  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true" className={`shrink-0 ${box}`} {...rest}>
      <path d={path} strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
