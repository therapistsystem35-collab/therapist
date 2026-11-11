import { useEffect, useRef, useState } from 'react';

/**
 * Library card cover: animated WebP (and GIF) stay on the first frame until hover.
 * Browsers cannot pause an animated `<img>`; we paint frame 0 onto a canvas and hide the
 * live image while idle. The animated file is loaded once (lazy) and kept so hover does
 * not re-download it.
 */
export function HoverPlayCover({ src }: { src: string }) {
  const imgRef = useRef<HTMLImageElement>(null);
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const frozenRef = useRef(false);
  const [playing, setPlaying] = useState(false);
  const [frozen, setFrozen] = useState(false);
  const [reduceMotion, setReduceMotion] = useState(false);

  useEffect(() => {
    const media = window.matchMedia('(prefers-reduced-motion: reduce)');
    const sync = () => setReduceMotion(media.matches);
    sync();
    media.addEventListener('change', sync);
    return () => media.removeEventListener('change', sync);
  }, []);

  useEffect(() => {
    frozenRef.current = false;
    setFrozen(false);
    setPlaying(false);
  }, [src]);

  function freezeFrame() {
    const img = imgRef.current;
    const canvas = canvasRef.current;
    if (!img || !canvas || img.naturalWidth < 1 || frozenRef.current) {
      return;
    }

    canvas.width = img.naturalWidth;
    canvas.height = img.naturalHeight;
    canvas.getContext('2d')?.drawImage(img, 0, 0);
    frozenRef.current = true;
    setFrozen(true);
  }

  function play() {
    if (reduceMotion) {
      return;
    }
    setPlaying(true);
  }

  function stop() {
    setPlaying(false);
  }

  const showLive = playing || !frozen;

  return (
    <div className="relative h-full w-full" onPointerEnter={play} onPointerLeave={stop}>
      <img
        ref={imgRef}
        src={src}
        alt=""
        loading="lazy"
        decoding="async"
        className={`absolute inset-0 h-full w-full object-cover ${showLive ? '' : 'hidden'}`}
        onLoad={freezeFrame}
      />
      <canvas
        ref={canvasRef}
        aria-hidden="true"
        className={`absolute inset-0 h-full w-full object-cover ${showLive ? 'hidden' : ''}`}
      />
    </div>
  );
}
