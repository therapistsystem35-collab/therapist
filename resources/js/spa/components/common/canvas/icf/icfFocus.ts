/** A screen rectangle, as getBoundingClientRect gives it. */
export interface ScreenBox {
  left: number;
  top: number;
  right: number;
  bottom: number;
}

/** Empty space kept around the card at the end of the zoom, in screen pixels. */
export const FOCUS_PADDING = 24;
const MIN_ZOOM = 0.5;
const MAX_ZOOM = 1.6;
/** Below this, the free part of the canvas is too small to aim at; the whole canvas is used instead. */
const MIN_REGION = 160;

/**
 * Where the camera ends when it zooms onto a card: the zoom and the canvas point to centre (React Flow's setCenter).
 *
 * The card must end whole, so it is fitted into the part of the canvas that can actually be seen: on screen (not
 * scrolled away) and not under the sheet that opens over the right side (`sheetWidth`, 0 when the sheet covers the
 * whole screen anyway). The zoom fits the card with FOCUS_PADDING around it, and the centre is moved so the card sits
 * in the middle of that free part rather than of the whole canvas.
 */
export function icfFocusView(
  node: { x: number; y: number; width: number; height: number },
  frame: ScreenBox,
  viewport: { width: number; height: number },
  sheetWidth: number,
): { x: number; y: number; zoom: number } {
  let region: ScreenBox = {
    left: Math.max(frame.left, 0),
    top: Math.max(frame.top, 0),
    right: Math.min(frame.right, viewport.width - sheetWidth),
    bottom: Math.min(frame.bottom, viewport.height),
  };
  if (region.right - region.left < MIN_REGION || region.bottom - region.top < MIN_REGION) {
    region = frame;
  }

  const regionWidth = region.right - region.left;
  const regionHeight = region.bottom - region.top;
  const zoom = Math.min(
    MAX_ZOOM,
    Math.max(MIN_ZOOM, Math.min((regionWidth - 2 * FOCUS_PADDING) / node.width, (regionHeight - 2 * FOCUS_PADDING) / node.height)),
  );

  // setCenter puts its point at the middle of the canvas; the card must land at the middle of the free region.
  const shiftX = (frame.left + frame.right) / 2 - (region.left + region.right) / 2;
  const shiftY = (frame.top + frame.bottom) / 2 - (region.top + region.bottom) / 2;

  return {
    x: node.x + node.width / 2 + shiftX / zoom,
    y: node.y + node.height / 2 + shiftY / zoom,
    zoom,
  };
}
