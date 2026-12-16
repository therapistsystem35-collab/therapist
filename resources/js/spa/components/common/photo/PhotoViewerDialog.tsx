import { useLayoutEffect, useRef, useState, type PointerEvent, type RefObject, type WheelEvent } from 'react';
import { Button } from '@/components/common/Button';
import { Icon, RotateCcwIcon, Trash2Icon, UploadIcon, XIcon, ZoomInIcon, ZoomOutIcon } from '@/components/common/icons';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';

export const VIEWER_MIN_ZOOM = 1;
export const VIEWER_MAX_ZOOM = 3;
export const VIEWER_ZOOM_STEP = 0.5;

export interface PhotoViewerLabels {
  title: string;
  change: string;
  remove: string;
  zoomIn: string;
  zoomOut: string;
  zoomReset: string;
  close: string;
}

export interface PhotoViewerDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  photoUrl: string;
  labels: PhotoViewerLabels;
  busy?: boolean;
  /** Where focus goes when the viewer closes (the photo button). */
  returnFocusTo?: RefObject<HTMLElement | null>;
  onChange: () => void;
  onRemove: () => void;
}

const clampZoom = (value: number) => Math.min(VIEWER_MAX_ZOOM, Math.max(VIEWER_MIN_ZOOM, value));
const distance = (a: { x: number; y: number }, b: { x: number; y: number }) => Math.hypot(a.x - b.x, a.y - b.y);

/**
 * Large view of the profile photo: dark backdrop, the photo as large as fits, zoom 1x to 3x (buttons, wheel, pinch,
 * double click), drag to pan while zoomed, and Change / Remove in the footer.
 */
export function PhotoViewerDialog({ open, onOpenChange, photoUrl, labels, busy = false, returnFocusTo, onChange, onRemove }: PhotoViewerDialogProps) {
  const [zoom, setZoom] = useState(VIEWER_MIN_ZOOM);
  const [offset, setOffset] = useState({ x: 0, y: 0 });
  const [dragging, setDragging] = useState(false);
  const stageRef = useRef<HTMLDivElement>(null);
  const imageRef = useRef<HTMLImageElement | null>(null);
  const transform = `translate(${offset.x}px, ${offset.y}px) scale(${zoom})`;
  const pointers = useRef(new Map<number, { x: number; y: number }>());
  const pinch = useRef<{ start: number; zoom: number } | null>(null);

  // Closing resets pan and zoom (during render, so the next open never shows the old view first).
  const [wasOpen, setWasOpen] = useState(open);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (!open) {
      setZoom(VIEWER_MIN_ZOOM);
      setOffset({ x: 0, y: 0 });
    }
  }

  // The pan and zoom change on every pointer move: set as a CSS variable on the element, not as a style prop.
  useLayoutEffect(() => {
    imageRef.current?.style.setProperty('--photo-transform', transform);
  }, [transform]);

  const bound = (next: { x: number; y: number }, level: number) => {
    const size = stageRef.current?.getBoundingClientRect().width ?? 0;
    const limit = (size * (level - 1)) / 2;
    return { x: Math.min(limit, Math.max(-limit, next.x)), y: Math.min(limit, Math.max(-limit, next.y)) };
  };

  const applyZoom = (value: number) => {
    const next = clampZoom(value);
    setZoom(next);
    setOffset((current) => (next === VIEWER_MIN_ZOOM ? { x: 0, y: 0 } : bound(current, next)));
  };

  const onWheel = (event: WheelEvent) => applyZoom(zoom + (event.deltaY < 0 ? VIEWER_ZOOM_STEP : -VIEWER_ZOOM_STEP));

  const onPointerDown = (event: PointerEvent) => {
    pointers.current.set(event.pointerId, { x: event.clientX, y: event.clientY });
    event.currentTarget.setPointerCapture?.(event.pointerId);
    if (pointers.current.size === 2) {
      const [a, b] = [...pointers.current.values()];
      pinch.current = { start: distance(a, b), zoom };
    }
    setDragging(true);
  };

  const onPointerMove = (event: PointerEvent) => {
    const previous = pointers.current.get(event.pointerId);
    if (!previous) return;
    const point = { x: event.clientX, y: event.clientY };
    pointers.current.set(event.pointerId, point);
    if (pointers.current.size === 2 && pinch.current && pinch.current.start > 0) {
      const [a, b] = [...pointers.current.values()];
      applyZoom(pinch.current.zoom * (distance(a, b) / pinch.current.start));
      return;
    }
    if (zoom > VIEWER_MIN_ZOOM) {
      setOffset((current) => bound({ x: current.x + point.x - previous.x, y: current.y + point.y - previous.y }, zoom));
    }
  };

  const onPointerUp = (event: PointerEvent) => {
    pointers.current.delete(event.pointerId);
    if (pointers.current.size < 2) pinch.current = null;
    if (pointers.current.size === 0) setDragging(false);
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton={false}
        aria-describedby={undefined}
        onCloseAutoFocus={(event) => {
          event.preventDefault();
          returnFocusTo?.current?.focus();
        }}
        className="flex w-[min(92vw,40rem)] max-w-none flex-col gap-4 rounded-2xl border-white/10 bg-neutral-950 p-4 text-white shadow-2xl sm:max-w-none sm:p-5"
      >
        <div className="flex items-center justify-between gap-3">
          <DialogTitle className="min-w-0 truncate text-base font-semibold text-white">{labels.title}</DialogTitle>
          <DialogClose asChild>
            <Button variant="ghost" iconOnly touch faceClassName="text-white hover:bg-white/10 hover:text-white">
              <Icon icon={XIcon} size="md" />
              {labels.close}
            </Button>
          </DialogClose>
        </div>
        <DialogDescription className="sr-only">{labels.title}</DialogDescription>
        <div
          ref={stageRef}
          data-testid="photo-stage"
          data-zoom={zoom}
          className={`relative mx-auto aspect-square w-full max-w-[min(90vw,40rem)] touch-none select-none overflow-hidden rounded-2xl bg-black/60 ring-1 ring-white/10 ${zoom > VIEWER_MIN_ZOOM ? (dragging ? 'cursor-grabbing' : 'cursor-grab') : 'cursor-zoom-in'}`}
          onWheel={onWheel}
          onDoubleClick={() => applyZoom(zoom > VIEWER_MIN_ZOOM ? VIEWER_MIN_ZOOM : 2)}
          onPointerDown={onPointerDown}
          onPointerMove={onPointerMove}
          onPointerUp={onPointerUp}
          onPointerCancel={onPointerUp}
        >
          <img
            ref={(node) => {
              imageRef.current = node;
              node?.style.setProperty('--photo-transform', transform);
            }}
            src={photoUrl}
            alt={labels.title}
            draggable={false}
            className={`size-full transform-(--photo-transform) object-cover ${dragging ? '' : 'transition-transform duration-150 motion-reduce:transition-none'}`}
          />
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-1 rounded-lg bg-white/10 p-1" role="group" aria-label={labels.title}>
            <Button variant="ghost" iconOnly touch disabled={zoom <= VIEWER_MIN_ZOOM} onClick={() => applyZoom(zoom - VIEWER_ZOOM_STEP)} faceClassName="text-white hover:bg-white/10 hover:text-white">
              <Icon icon={ZoomOutIcon} size="md" />
              {labels.zoomOut}
            </Button>
            <span className="min-w-10 text-center text-small tabular-nums" aria-live="polite">{`${zoom}x`}</span>
            <Button variant="ghost" iconOnly touch disabled={zoom >= VIEWER_MAX_ZOOM} onClick={() => applyZoom(zoom + VIEWER_ZOOM_STEP)} faceClassName="text-white hover:bg-white/10 hover:text-white">
              <Icon icon={ZoomInIcon} size="md" />
              {labels.zoomIn}
            </Button>
            <Button variant="ghost" iconOnly touch disabled={zoom === VIEWER_MIN_ZOOM} onClick={() => applyZoom(VIEWER_MIN_ZOOM)} faceClassName="text-white hover:bg-white/10 hover:text-white">
              <Icon icon={RotateCcwIcon} size="md" />
              {labels.zoomReset}
            </Button>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="primary" size="md" touch disabled={busy} icon={<Icon icon={UploadIcon} />} onClick={onChange}>
              {labels.change}
            </Button>
            <Button variant="danger-outline" size="md" touch disabled={busy} icon={<Icon icon={Trash2Icon} />} onClick={onRemove} faceClassName="border-red-400/60 bg-transparent text-red-300 hover:bg-red-500/15 hover:text-red-200">
              {labels.remove}
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}
