import { cn } from '@/lib/cn';
import { avatarClass, avatarFallbackClass } from './classes';

/** Production x-laralcn.avatar: the picture, or the first letter of the name on a muted disc. */
export function PatientAvatar({ src, name, alt = '', rounded = false }: { src: string | null; name: string; alt?: string; rounded?: boolean }) {
  return (
    <span className={cn(avatarClass, rounded && 'rounded-patient-shell-avatar')}>
      {src ? (
        <img src={src} alt={alt} className="size-full aspect-square object-cover" />
      ) : (
        <span data-pt="avatar-initial" className={avatarFallbackClass} aria-hidden="true">
          {(Array.from(name)[0] ?? '').toUpperCase()}
        </span>
      )}
    </span>
  );
}
