import { useEffect, useRef, useState } from 'react';

/**
 * Animated WebP or GIF. The first frame stays on a canvas. The animation plays
 * only while the cover is hovered or focused.
 */
export function AnimatedCover({
  src,
  alt = '',
  fit = 'cover',
}: {
  src?: string | null;
  alt?: string;
  fit?: 'cover' | 'contain';
}) {
  const url = typeof src === 'string' ? src : '';
  const posterRef = useRef<HTMLCanvasElement>(null);
  const [playing, setPlaying] = useState(false);
  const [posterReady, setPosterReady] = useState(false);
  const contain = fit === 'contain';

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

  return (
    <div
      className={
        contain
          ? 'relative z-0 grid w-fit max-w-full place-items-center overflow-hidden rounded-control bg-slate-50'
          : 'absolute inset-0 z-[1] overflow-hidden bg-slate-900'
      }
      onMouseEnter={play}
      onMouseLeave={() => setPlaying(false)}
      onFocus={play}
      onBlur={() => setPlaying(false)}
      tabIndex={0}
      role="img"
      aria-label={alt}
    >
      {contain ? null : <div className="absolute inset-0 z-0 bg-gray-50" aria-hidden="true" />}
      <canvas
        ref={posterRef}
        className={
          contain
            ? `relative z-[1] col-start-1 row-start-1 block h-auto max-h-[min(70vh,36rem)] w-auto max-w-full object-contain transition-opacity duration-150 ${posterReady ? 'opacity-100' : 'opacity-0'}`
            : `absolute inset-0 z-[1] block h-full w-full object-cover object-center transition-opacity duration-150 ${posterReady && !playing ? 'opacity-100' : 'opacity-0'}`
        }
        aria-hidden="true"
      />
      <img
        className={
          contain
            ? `relative z-[2] col-start-1 row-start-1 block h-auto max-h-[min(70vh,36rem)] w-auto max-w-full object-contain pointer-events-none ${playing ? 'opacity-100' : 'opacity-0'}`
            : `pointer-events-none absolute inset-0 z-[2] block h-full w-full object-cover object-center ${playing ? 'opacity-100' : 'opacity-0'}`
        }
        alt=""
        decoding="async"
        draggable={false}
        src={playing ? url : undefined}
      />
    </div>
  );
}
