import type { ReactNode } from 'react';
import { Avatar as UiAvatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { cn } from '@/lib/cn';

/** Account image, on shadcn's Avatar. Shows the first letter until the image loads, or when it fails. */
export function Avatar({
  src,
  alt = '',
  fallback,
  shape = 'circle',
  size = 'sm',
  tone = 'neutral',
}: {
  src?: string | null;
  alt?: string;
  fallback?: ReactNode;
  shape?: 'circle' | 'rounded';
  size?: 'sm' | 'md';
  tone?: 'neutral' | 'primary';
}) {
  const radius = shape === 'rounded' ? 'rounded-lg' : undefined;

  return (
    <UiAvatar size={size === 'md' ? 'lg' : 'default'} className={radius}>
      {src ? <AvatarImage src={src} alt={alt} className="object-cover" /> : null}
      <AvatarFallback aria-hidden="true" className={cn(radius, tone === 'primary' && 'bg-primary/15 font-semibold text-primary')}>
        {fallback}
      </AvatarFallback>
    </UiAvatar>
  );
}
