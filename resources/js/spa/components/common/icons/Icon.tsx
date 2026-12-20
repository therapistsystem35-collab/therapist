import type { LucideProps } from 'lucide-react';
import { OUTLINE_ICONS, type IconComponent, type IconName } from './registry';

export type IconSize = 'sm' | 'md' | 'lg';

export const ICON_SIZE_CLASS: Record<IconSize, string> = {
  sm: 'size-4',
  md: 'size-5',
  lg: 'size-8',
};

type BaseIconProps = Omit<LucideProps, 'className' | 'style' | 'size' | 'ref'> & {
  size?: IconSize;
  /** Set for an icon that carries meaning on its own (role="img"); unset icons are aria-hidden. */
  label?: string;
  /** A directional glyph (back arrow) that flips under dir="rtl". */
  mirrored?: boolean;
};

type IconProps = BaseIconProps & {
  icon: IconComponent;
};

/** A Lucide icon at a token size, so pages never size icons by class. Color is currentColor. */
export function Icon({ icon: Glyph, size = 'sm', label, mirrored = false, ...rest }: IconProps) {
  return (
    <Glyph
      aria-hidden={label ? undefined : true}
      aria-label={label}
      role={label ? 'img' : undefined}
      {...rest}
      className={`shrink-0 ${ICON_SIZE_CLASS[size]}${mirrored ? ' rtl:-scale-x-100' : ''}`}
    />
  );
}

/** An icon picked by registry name, for icons chosen at runtime. */
export function UiIcon({ name, size = 'md', ...rest }: BaseIconProps & { name: IconName }) {
  return <Icon icon={OUTLINE_ICONS[name]} size={size} {...rest} />;
}
