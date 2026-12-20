import { createContext, useContext } from 'react';

/** What a booking screen can do; BookingPage provides it, the screen tests pass no-ops. */
export interface BookingActions {
  /** A request is on its way: buttons show busy and further presses are ignored. */
  pending: boolean;
  /** A booking URL is shown in place; anything else is a normal page load. */
  go: (url: string) => void;
  /** POSTs to a booking URL and shows what it answers. */
  submit: (url: string, body: Record<string, unknown>) => Promise<void>;
  /** The time step: loads one day's times in place. */
  loadTimes: (date: string, month: string) => Promise<void>;
  timesLoading: boolean;
}

export const noBookingActions: BookingActions = {
  pending: false,
  go: () => undefined,
  submit: async () => undefined,
  loadTimes: async () => undefined,
  timesLoading: false,
};

const BookingActionsContext = createContext<BookingActions>(noBookingActions);

export const BookingActionsProvider = BookingActionsContext.Provider;

export function useBookingActions(): BookingActions {
  return useContext(BookingActionsContext);
}

/** Booking and manage URLs are shown in place; everything else (maps, tel:, the public site) is a page load. */
export function isBookingUrl(url: string): boolean {
  return /^\/(book|booking)\//.test(url);
}
