import { cn } from '@/lib/cn';

/** Production x-laralcn.avatar: the picture, or the first letter of the name on a muted disc. */
export function PatientAvatar({ src, name, alt = '', rounded = false }: { src: string | null; name: string; alt?: string; rounded?: boolean }) {
  return (
    <span className={cn('pshell-avatar', rounded && 'pshell-avatar--rounded')}>
      {src ? (
        <img src={src} alt={alt} />
      ) : (
        <span className="pshell-avatar__fallback" aria-hidden="true">
          {(Array.from(name)[0] ?? '').toUpperCase()}
        </span>
      )}
    </span>
  );
}
