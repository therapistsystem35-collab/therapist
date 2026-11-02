import { resolveIcon } from '../../components/icons';

/** Nav item icon from the shell payload name (`heroicon-o-*`). */
export function NavIcon({ name, className }: { name: string | null; className: string }) {
  const Icon = resolveIcon(name);
  if (!Icon) {
    return null;
  }
  return <Icon className={className} />;
}
