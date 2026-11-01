import { useEffect, useRef, useState } from 'react';
import { cn } from '../../lib/cn';

/**
 * AnimatedCover — React port of resources/views/components/ui/animated-cover.blade.php
 * + public/js/filament/shared/animated-cover.js (`tmAnimatedCover`).
 * Animated WebP/GIF: the first frame is drawn on a canvas poster; the animation plays only while
 * hovered or focused (the live <img> gets its src only then).
 *
 *   div.tm-animated-cover[.is-playing] tabindex=0 role=img aria-label
 *     div.tm-animated-cover__fallback · canvas.tm-animated-cover__poster[.is-ready] · img.tm-animated-cover__live
 */
export function AnimatedCover({ src, alt = '', className }: { src?: string | null; alt?: string; className?: string }) {
  const url = typeof src === 'string' ? src : '';
  const posterRef = useRef<HTMLCanvasElement>(null);
  const [playing, setPlaying] = useState(false);
  const [posterReady, setPosterReady] = useState(false);

  useEffect(() => {
    setPosterReady(false);
    if (!url) {
      return;
    }
    let cancelled = false;
    const probe = new Image();
    probe.decoding = 'async';
    probe.onload = () => {
      const canvas = posterRef.current;
      if (cancelled || !canvas) {
        return;
      }
      canvas.width = probe.naturalWidth || 1;
      canvas.height = probe.naturalHeight || 1;
      const ctx = canvas.getContext('2d');
      if (!ctx) {
        return;
      }
      ctx.drawImage(probe, 0, 0);
      setPosterReady(true);
    };
    probe.onerror = () => {
      if (!cancelled) {
        setPosterReady(false);
      }
    };
    probe.src = url;
    return () => {
      cancelled = true;
    };
  }, [url]);

  const play = () => {
    if (url) {
      setPlaying(true);
    }
  };
  const pause = () => setPlaying(false);

  return (
    <div
      className={cn('tm-animated-cover', playing && 'is-playing', className)}
      onMouseEnter={play}
      onMouseLeave={pause}
      onFocus={play}
      onBlur={pause}
      tabIndex={0}
      role="img"
      aria-label={alt}
    >
      <div className="tm-animated-cover__fallback" aria-hidden="true" />
      <canvas ref={posterRef} className={cn('tm-animated-cover__poster', posterReady && 'is-ready')} aria-hidden="true" />
      {/* No src while paused: the browser stops decoding the animation (Blade clears src on pause). */}
      <img className="tm-animated-cover__live" alt="" decoding="async" draggable={false} src={playing ? url : undefined} />
    </div>
  );
}
