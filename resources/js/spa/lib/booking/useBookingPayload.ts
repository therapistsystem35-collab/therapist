import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { spaConfig } from '@/lib/spaConfig';
import { isBookingUrl, type BookingActions } from './BookingActions';
import { bookingRequest, type BookingAnswer } from './request';
import type { BookingPayload } from './types';

let embeddedTaken = false;

/** The screen the server embedded in the host document (spa.booking): only for the first page shown. */
function takeEmbedded(): BookingPayload | null {
  if (embeddedTaken) {
    return null;
  }

  embeddedTaken = true;
  const embedded = (spaConfig() as { booking?: BookingPayload }).booking;

  return embedded && typeof embedded.screen === 'string' ? embedded : null;
}

/**
 * The booking screen for the current URL, and the actions its screens use. The first screen comes
 * embedded in the page; every later one is the same URL as JSON. A POST answers with the next step's screen
 * and its `url` (the address moves there without a second request), a screen without `url` (shown in place,
 * the URL stays), a redirect (outside the flow), or 422 field errors (added to this screen). When no
 * answer comes at all (offline), `offline` carries a retry for the screen to show a "No connection" card;
 * nothing reloads the page.
 */
export function useBookingPayload(): { payload: BookingPayload | null; actions: BookingActions; offline: { retry: () => void; server?: boolean } | null } {
  const location = useLocation();
  const navigate = useNavigate();
  const url = location.pathname + location.search;
  const currentUrl = useRef(url);
  currentUrl.current = url;
  const [payload, setPayload] = useState<BookingPayload | null>(takeEmbedded);
  const [pending, setPending] = useState(false);
  const timesRequest = useRef(0);
  const [timesLoading, setTimesLoading] = useState(false);
  const [offline, setOffline] = useState<{ retry: () => void; server?: boolean } | null>(null);
  const submitRef = useRef<((target: string, body: Record<string, unknown>) => Promise<void>) | null>(null);
  const inFlight = useRef(false);
  const shownKey = useRef<string | null>(payload ? location.key : null);
  // The screen a post already answered for the address it moves to: shown there without asking again.
  const handedOver = useRef<{ url: string; payload: BookingPayload } | null>(null);

  const go = useCallback(
    (target: string) => {
      if (isBookingUrl(target)) {
        navigate(target);
      } else {
        window.location.assign(target);
      }
    },
    [navigate],
  );

  const apply = useCallback(
    (answer: BookingAnswer, fallbackUrl: string, retry: () => void) => {
      if (answer.kind === 'offline' || answer.kind === 'server_error') {
        setOffline({ retry, server: answer.kind === 'server_error' });
        return;
      }

      setOffline(null);

      switch (answer.kind) {
        case 'screen':
          if (answer.url !== undefined && answer.url !== currentUrl.current) {
            handedOver.current = { url: answer.url, payload: answer.payload };
            navigate(answer.url);
            return;
          }

          setPayload(answer.payload);
          window.scrollTo(0, 0);
          return;
        case 'redirect':
          if (answer.external || !isBookingUrl(answer.to)) {
            window.location.assign(answer.to);
          } else {
            navigate(answer.to);
          }
          return;
        case 'invalid':
          setPayload((current) => (current ? { ...current, props: { ...current.props, errors: answer.errors } } : current));
          return;
        default:
          window.location.assign(fallbackUrl);
      }
    },
    [navigate],
  );

  useEffect(() => {
    if (shownKey.current === location.key) {
      return;
    }

    shownKey.current = location.key;
    timesRequest.current++;
    setTimesLoading(false);

    const handed = handedOver.current;
    handedOver.current = null;

    if (handed !== null && handed.url === url) {
      setOffline(null);
      setPayload(handed.payload);
      window.scrollTo(0, 0);
      return;
    }

    let cancelled = false;

    const show = (): void => {
      void bookingRequest('get', url).then((answer) => {
        if (!cancelled) {
          apply(answer, url, show);
        }
      });
    };
    show();

    return () => {
      cancelled = true;
    };
  }, [apply, location.key, url]);

  const submit = useCallback(
    async (target: string, body: Record<string, unknown>) => {
      // The ref answers at once; the state in this closure can be one render late.
      if (pending || inFlight.current) {
        return;
      }

      inFlight.current = true;
      setPending(true);
      const answer = await bookingRequest('post', target, body);
      inFlight.current = false;
      setPending(false);
      apply(answer, url, () => void submitRef.current?.(target, body));
    },
    [apply, pending, url],
  );

  submitRef.current = submit;

  const loadTimes = useCallback(
    async (date: string, month: string): Promise<void> => {
      const slug = typeof payload?.props.slug === 'string' ? payload.props.slug : '';
      const page = `/book/${slug}/time?date=${encodeURIComponent(date)}&month=${encodeURIComponent(month)}`;

      // Rapid date changes can complete out of order. Only the latest may update slots or history.
      const request = ++timesRequest.current;
      setTimesLoading(true);
      const answer = await bookingRequest('get', `/book/${slug}/times?date=${encodeURIComponent(date)}`);
      if (request !== timesRequest.current) return;
      setTimesLoading(false);

      if (answer.kind === 'offline' || answer.kind === 'server_error') {
        setOffline({ retry: () => void loadTimes(date, month), server: answer.kind === 'server_error' });
        return;
      }

      if (answer.kind !== 'screen') {
        window.location.assign(page);
        return;
      }

      setOffline(null);

      setPayload((current) => (current ? { ...current, props: { ...current.props, ...answer.payload.props } } : current));
      window.history.replaceState(window.history.state, '', page);
    },
    [payload],
  );

  const actions = useMemo<BookingActions>(
    () => ({ pending, go, submit, loadTimes, timesLoading }),
    [go, loadTimes, pending, submit, timesLoading],
  );

  return { payload, actions, offline };
}
