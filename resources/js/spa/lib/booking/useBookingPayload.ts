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
 * embedded in the page; every later one is the same URL as JSON. A POST answers with a redirect (the
 * next step), a screen (shown in place, the URL stays), or 422 field errors (added to this screen).
 */
export function useBookingPayload(): { payload: BookingPayload | null; actions: BookingActions } {
  const location = useLocation();
  const navigate = useNavigate();
  const url = location.pathname + location.search;
  const [payload, setPayload] = useState<BookingPayload | null>(takeEmbedded);
  const [pending, setPending] = useState(false);
  const [timesLoading, setTimesLoading] = useState(false);
  const shownKey = useRef<string | null>(payload ? location.key : null);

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
    (answer: BookingAnswer, fallbackUrl: string) => {
      switch (answer.kind) {
        case 'screen':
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
    let cancelled = false;

    void bookingRequest('get', url).then((answer) => {
      if (!cancelled) {
        apply(answer, url);
      }
    });

    return () => {
      cancelled = true;
    };
  }, [apply, location.key, url]);

  const submit = useCallback(
    async (target: string, body: Record<string, unknown>) => {
      if (pending) {
        return;
      }

      setPending(true);
      const answer = await bookingRequest('post', target, body);
      setPending(false);
      apply(answer, url);
    },
    [apply, pending, url],
  );

  const loadTimes = useCallback(
    async (date: string, month: string) => {
      const slug = typeof payload?.props.slug === 'string' ? payload.props.slug : '';
      const page = `/book/${slug}/time?date=${encodeURIComponent(date)}&month=${encodeURIComponent(month)}`;

      setTimesLoading(true);
      const answer = await bookingRequest('get', `/book/${slug}/times?date=${encodeURIComponent(date)}`);
      setTimesLoading(false);

      if (answer.kind !== 'screen') {
        window.location.assign(page);
        return;
      }

      setPayload((current) => (current ? { ...current, props: { ...current.props, ...answer.payload.props, picked: date } } : current));
      window.history.replaceState(window.history.state, '', page);
    },
    [payload],
  );

  const actions = useMemo<BookingActions>(
    () => ({ pending, go, submit, loadTimes, timesLoading }),
    [go, loadTimes, pending, submit, timesLoading],
  );

  return { payload, actions };
}
