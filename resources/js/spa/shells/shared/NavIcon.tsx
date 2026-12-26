import { Icon, type IconSize, resolveIcon } from '@/components/common/icons';

/** Nav item icon from the shell payload name (`heroicon-o-*`). */
export function NavIcon({ name, size = 'md' }: { name: string | null; size?: IconSize }) {
  const Component = resolveIcon(name);
  if (!Component) {
    return null;
  }
  return <Icon icon={Component} size={size} />;
}
