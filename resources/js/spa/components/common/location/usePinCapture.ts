import { useCallback, useRef, useState } from 'react';
import { captureCoordinates, type CaptureFailure } from './pin';

export type PinCapture = {
  status: 'idle' | 'locating' | 'confirm' | 'failed';
  latitude: string;
  longitude: string;
  accuracy: number | null;
  reason: CaptureFailure | '';
};

const IDLE: PinCapture = { status: 'idle', latitude: '', longitude: '', accuracy: null, reason: '' };

/**
 * The "Use my current location" route: idle, locating, confirm (a capture waiting to be accepted) or failed.
 * `reset` also drops a capture still in flight, so it lands on nothing.
 */
export function usePinCapture() {
  const [state, setState] = useState<PinCapture>(IDLE);
  const token = useRef(0);
  const locating = useRef(false);

  const reset = useCallback(() => {
    token.current += 1;
    locating.current = false;
    setState(IDLE);
  }, []);

  const capture = useCallback(() => {
    if (locating.current) return;
    locating.current = true;
    const mine = ++token.current;
    setState({ ...IDLE, status: 'locating' });
    void captureCoordinates().then((result) => {
      if (mine !== token.current) return;
      locating.current = false;
      setState(result.ok
        ? { status: 'confirm', latitude: result.latitude, longitude: result.longitude, accuracy: result.accuracy, reason: '' }
        : { ...IDLE, status: 'failed', reason: result.reason });
    });
  }, []);

  return { state, capture, reset };
}
