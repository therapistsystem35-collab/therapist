/*
 * The map pin of a clinic location: the browser-location capture (a port of public/js/shared/geolocate.js on main)
 * and the two display helpers. Coordinates are saved as the full strings; the screen shows five decimals.
 */

/** The Geolocation API's own timeout starts only once permission is granted. */
export const POSITION_TIMEOUT_MS = 15000;
/** A prompt the user ignores never calls back, so a watchdog settles the capture. */
export const WATCHDOG_MS = 25000;

export type CaptureFailure = 'unsupported' | 'insecure' | 'denied' | 'unavailable' | 'timeout';

export type CaptureResult =
  | { ok: true; latitude: string; longitude: string; accuracy: number | null }
  | { ok: false; reason: CaptureFailure };

export function pinMapsUrl(latitude: string, longitude: string): string {
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${latitude},${longitude}`)}`;
}

/** Five decimals is about a metre; the full value is still what gets saved. */
export function pinLabel(latitude: string, longitude: string): string {
  const round = (value: string) => {
    const number = Number(value);
    return Number.isFinite(number) ? number.toFixed(5) : value;
  };
  return `${round(latitude)}, ${round(longitude)}`;
}

/** One-shot browser location. Always resolves, never rejects. */
export function captureCoordinates(): Promise<CaptureResult> {
  return new Promise((resolve) => {
    if (window.isSecureContext === false) {
      resolve({ ok: false, reason: 'insecure' });
      return;
    }
    if (!('geolocation' in navigator) || typeof navigator.geolocation?.getCurrentPosition !== 'function') {
      resolve({ ok: false, reason: 'unsupported' });
      return;
    }

    let settled = false;
    const settle = (result: CaptureResult) => {
      if (settled) return;
      settled = true;
      window.clearTimeout(watchdog);
      resolve(result);
    };
    const watchdog = window.setTimeout(() => settle({ ok: false, reason: 'timeout' }), WATCHDOG_MS);

    try {
      navigator.geolocation.getCurrentPosition(
        (position) => {
          const latitude = Number(position?.coords?.latitude);
          const longitude = Number(position?.coords?.longitude);
          if (!Number.isFinite(latitude) || !Number.isFinite(longitude) || Math.abs(latitude) > 90 || Math.abs(longitude) > 180) {
            settle({ ok: false, reason: 'unavailable' });
            return;
          }
          const accuracy = Number(position.coords.accuracy);
          settle({ ok: true, latitude: latitude.toFixed(7), longitude: longitude.toFixed(7), accuracy: Number.isFinite(accuracy) ? Math.round(accuracy) : null });
        },
        (error) => settle({ ok: false, reason: error?.code === 1 ? 'denied' : error?.code === 3 ? 'timeout' : 'unavailable' }),
        { enableHighAccuracy: true, timeout: POSITION_TIMEOUT_MS, maximumAge: 0 },
      );
    } catch {
      settle({ ok: false, reason: 'unsupported' });
    }
  });
}
