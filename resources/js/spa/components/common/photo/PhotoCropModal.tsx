import { useCallback, useEffect, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Button } from '@/components/common/Button';
import { Icon, RefreshCwIcon } from '@/components/common/icons';
import { FormModal } from '@/components/common/modal/FormModal';

export const CROP_OUTPUT_SIZE = 1024;
export const CROP_OUTPUT_QUALITY = 0.92;
const MIN_ZOOM = 1;
const MAX_ZOOM = 4;
const KEY_STEP = 12;
const FALLBACK_STAGE = 280;

export interface PhotoCropLabels {
  title: string;
  subtitle: string;
  /** Names the draggable preview and says how to use it from the keyboard. */
  stage: string;
  zoom: string;
  reset: string;
  cancel: string;
  save: string;
  saving: string;
  openError: string;
  prepareError: string;
}

export interface PhotoCropModalProps {
  /** The picked image. The modal is open while this is set. */
  file: File | null;
  /** The upload is running: the modal locks and Save shows its busy label. */
  busy?: boolean;
  labels: PhotoCropLabels;
  onCancel: () => void;
  /** The framed square as a 1024x1024 JPEG. */
  onSave: (file: File) => void;
}

interface Placement {
  zoom: number;
  x: number;
  y: number;
}

const clamp = (value: number, low: number, high: number) => Math.min(high, Math.max(low, value));

/** The image is scaled to cover the square at zoom 1; zoom multiplies that. */
const scaleOf = (img: HTMLImageElement, stage: number, zoom: number) => Math.max(stage / img.naturalWidth, stage / img.naturalHeight) * zoom;

/** Keeps the image covering the whole square, so no empty edge ends up in the circle. */
function clampPlacement(img: HTMLImageElement, stage: number, next: Placement): Placement {
  const scale = scaleOf(img, stage, next.zoom);
  return {
    zoom: next.zoom,
    x: clamp(next.x, Math.min(0, stage - img.naturalWidth * scale), 0),
    y: clamp(next.y, Math.min(0, stage - img.naturalHeight * scale), 0),
  };
}

function centered(img: HTMLImageElement, stage: number): Placement {
  const scale = scaleOf(img, stage, MIN_ZOOM);
  return { zoom: MIN_ZOOM, x: (stage - img.naturalWidth * scale) / 2, y: (stage - img.naturalHeight * scale) / 2 };
}

/**
 * Crop step for a profile photo: drag (or arrow keys) to move, slider to zoom 1-4, the circle shows what is kept.
 * Client side only: Save hands back a 1024x1024 JPEG drawn from the framed square.
 */
export function PhotoCropModal({ file, busy = false, labels, onCancel, onSave }: PhotoCropModalProps) {
  const [img, setImg] = useState<HTMLImageElement | null>(null);
  const [stage, setStage] = useState(FALLBACK_STAGE);
  const [placement, setPlacement] = useState<Placement>({ zoom: MIN_ZOOM, x: 0, y: 0 });
  const [error, setError] = useState('');
  const [dragging, setDragging] = useState(false);
  const stageRef = useRef<HTMLDivElement>(null);
  const imgRef = useRef<HTMLImageElement>(null);
  const grab = useRef<{ x: number; y: number } | null>(null);
  const openError = labels.openError;
  const [seenFile, setSeenFile] = useState(file);

  if (seenFile !== file) {
    setSeenFile(file);
    if (!file) {
      setImg(null);
      setError('');
    }
  }

  useEffect(() => {
    if (!file) return undefined;
    const url = URL.createObjectURL(file);
    const image = new Image();
    let live = true;
    image.onload = () => {
      if (live) setImg(image);
    };
    image.onerror = () => {
      if (live) setError(openError);
    };
    image.src = url;
    return () => {
      live = false;
      URL.revokeObjectURL(url);
    };
  }, [file, openError]);

  useLayoutEffect(() => {
    if (!img) return;
    const size = stageRef.current?.clientWidth || FALLBACK_STAGE;
    setStage(size);
    setPlacement(centered(img, size));
  }, [img]);

  useEffect(() => {
    if (!img) return undefined;
    const onResize = () => {
      const next = stageRef.current?.clientWidth;
      if (!next) return;
      setStage((previous) => {
        const ratio = next / previous;
        setPlacement((p) => clampPlacement(img, next, { zoom: p.zoom, x: p.x * ratio, y: p.y * ratio }));
        return next;
      });
    };
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, [img]);

  useLayoutEffect(() => {
    const el = imgRef.current;
    if (!el || !img) return;
    const scale = scaleOf(img, stage, placement.zoom);
    el.style.width = `${img.naturalWidth * scale}px`;
    el.style.height = `${img.naturalHeight * scale}px`;
    el.style.transform = `translate3d(${placement.x}px, ${placement.y}px, 0)`;
    el.style.opacity = '1';
  }, [img, stage, placement]);

  const zoomTo = useCallback(
    (next: number) => {
      if (!img) return;
      const zoom = clamp(next, MIN_ZOOM, MAX_ZOOM);
      setPlacement((p) => {
        const ratio = scaleOf(img, stage, zoom) / scaleOf(img, stage, p.zoom);
        const center = stage / 2;
        return clampPlacement(img, stage, { zoom, x: center - (center - p.x) * ratio, y: center - (center - p.y) * ratio });
      });
    },
    [img, stage],
  );

  const moveBy = (dx: number, dy: number) => {
    if (!img) return;
    setPlacement((p) => clampPlacement(img, stage, { ...p, x: p.x + dx, y: p.y + dy }));
  };

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    const moves: Record<string, [number, number]> = { ArrowLeft: [KEY_STEP, 0], ArrowRight: [-KEY_STEP, 0], ArrowUp: [0, KEY_STEP], ArrowDown: [0, -KEY_STEP] };
    const move = moves[event.key];
    if (move) {
      event.preventDefault();
      moveBy(move[0], move[1]);
    } else if (event.key === '+' || event.key === '=') {
      event.preventDefault();
      zoomTo(placement.zoom + 0.1);
    } else if (event.key === '-') {
      event.preventDefault();
      zoomTo(placement.zoom - 0.1);
    }
  };

  const onPointerDown = (event: PointerEvent<HTMLDivElement>) => {
    event.preventDefault();
    event.currentTarget.focus();
    event.currentTarget.setPointerCapture?.(event.pointerId);
    grab.current = { x: event.clientX - placement.x, y: event.clientY - placement.y };
    setDragging(true);
  };

  const onPointerMove = (event: PointerEvent<HTMLDivElement>) => {
    const from = grab.current;
    if (!from || !img) return;
    setPlacement((p) => clampPlacement(img, stage, { ...p, x: event.clientX - from.x, y: event.clientY - from.y }));
  };

  const endDrag = () => {
    grab.current = null;
    setDragging(false);
  };

  const save = () => {
    if (!img || busy) return;
    const canvas = document.createElement('canvas');
    canvas.width = CROP_OUTPUT_SIZE;
    canvas.height = CROP_OUTPUT_SIZE;
    const ctx = canvas.getContext('2d');
    if (!ctx) {
      setError(labels.prepareError);
      return;
    }
    const scale = scaleOf(img, stage, placement.zoom);
    ctx.fillStyle = 'white';
    ctx.fillRect(0, 0, CROP_OUTPUT_SIZE, CROP_OUTPUT_SIZE);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(img, -placement.x / scale, -placement.y / scale, stage / scale, stage / scale, 0, 0, CROP_OUTPUT_SIZE, CROP_OUTPUT_SIZE);
    canvas.toBlob(
      (blob) => {
        if (!blob) {
          setError(labels.prepareError);
          return;
        }
        setError('');
        onSave(new File([blob], 'profile-photo.jpg', { type: 'image/jpeg' }));
      },
      'image/jpeg',
      CROP_OUTPUT_QUALITY,
    );
  };

  return (
    <FormModal
      title={labels.title}
      subtitle={labels.subtitle}
      dialogId="profile-photo-crop"
      open={file !== null}
      onClose={onCancel}
      locked={busy}
      confirmDiscard={false}
      size="narrow"
      footerCancel
      cancelLabel={labels.cancel}
      footer={
        <Button variant="primary" busy={busy} busyLabel={labels.saving} disabled={!img} onClick={save}>
          {labels.save}
        </Button>
      }
    >
      <div className="mx-auto w-full max-w-72">
        <div
          ref={stageRef}
          tabIndex={0}
          role="group"
          aria-label={labels.stage}
          onPointerDown={onPointerDown}
          onPointerMove={onPointerMove}
          onPointerUp={endDrag}
          onPointerCancel={endDrag}
          onKeyDown={onKeyDown}
          className={`relative aspect-square w-full touch-none select-none overflow-hidden rounded-lg bg-muted outline-none focus-visible:ring-2 focus-visible:ring-primary ${dragging ? 'cursor-grabbing' : 'cursor-grab'}`}
        >
          <img ref={imgRef} src={img?.src || undefined} alt="" draggable={false} className="absolute start-0 top-0 max-w-none opacity-0" />
          <span aria-hidden="true" className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_center,transparent_calc(50%-1px),color-mix(in_oklab,black_55%,transparent)_50%)]" />
        </div>
      </div>
      <div className="flex items-center gap-3">
        <input
          type="range"
          aria-label={labels.zoom}
          min={MIN_ZOOM}
          max={MAX_ZOOM}
          step={0.01}
          value={placement.zoom}
          disabled={!img}
          onChange={(event) => zoomTo(Number(event.target.value))}
          className="h-6 min-w-0 flex-1 accent-primary"
        />
        <Button variant="secondary" size="sm" icon={<Icon icon={RefreshCwIcon} />} disabled={!img || busy} onClick={() => img && setPlacement(centered(img, stage))}>
          {labels.reset}
        </Button>
      </div>
      {error ? <p role="alert" className="text-small text-destructive">{error}</p> : null}
    </FormModal>
  );
}
