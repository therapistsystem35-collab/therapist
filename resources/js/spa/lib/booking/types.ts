import type { Locale } from '@/lib/i18n/translator';

/**
 * The JSON of one public booking screen (App\Domains\Booking\Presentation\BookingScreenData).
 * The recorded examples are tests/Feature/Domains/Booking/Snapshots/*.json.
 */
export type BookingScreenName =
  | 'landing'
  | 'location'
  | 'time'
  | 'times'
  | 'details'
  | 'code'
  | 'patient'
  | 'review'
  | 'done'
  | 'closed'
  | 'inactive'
  | 'taken'
  | 'notice'
  | 'manage'
  | 'manage-confirm'
  | 'manage-change'
  | 'manage-gone'
  | 'manage-limited';

export interface DayLabel {
  date: string;
  day: string;
  day_with_year: string;
}

export interface Place {
  id: number | string;
  name: string;
  address: string;
}

export interface Slot {
  date: string;
  start_time: string;
  end_time: string;
  duration_min: number;
  part_of_day: 'morning' | 'afternoon' | 'evening';
  zone_label: string;
  label: string;
}

export interface Progress {
  step: number;
  total: number;
  back: string;
  /** The step's name ('time', 'details'...), for "Step 2 of 4: Day and time". */
  key?: string;
}

/** The slot picked on the time step, as the details and code screens show it (BookingScreenParts::chosenSlot). */
export interface ChosenSlot {
  day: string;
  time: string;
  duration: number;
  location: string | null;
  changeUrl: string;
}

export interface Header {
  mode: 'auto' | 'chosen' | 'none';
  photoUrl: string | null;
  location: Place | null;
  locationCount: number;
  directions: string | null;
  changeUrl: string | null;
}

export interface Summary {
  therapist?: string | null;
  date?: DayLabel | null;
  time?: string | null;
  timeLabel?: string | null;
  duration?: number;
  zone?: string | null;
  location?: Place | null;
  directions?: string | null;
  patient?: string | null;
  type?: 'new' | 'returning' | null;
  /** Set only when the booking is for someone other than the person typing. */
  bookingFor?: string | null;
  bookerName?: string | null;
}

/** Keys every screen may carry; each screen reads its own on top (see the screens). */
export interface BookingProps {
  slug?: string;
  therapist?: { id: number | string; name: string; initials: string } | null;
  therapistName?: string;
  header?: Header;
  progress?: Progress;
  clinicPhone?: string;
  clinicLinks?: { call: string | null; whatsApp: string | null };
  /** Closed page: why (the title), and one entry per location when their phones differ. */
  closedKind?: 'off' | 'unavailable' | 'paused';
  contacts?: { name: string | null; phone: string; call: string | null; whatsApp: string | null }[];
  /** Field errors flashed by the last failed step. */
  errors?: Record<string, string[]>;
  /** What the patient typed before that failed step. */
  old?: Record<string, string>;
  bookingNotice?: string;
  /** A screen answered straight from a post: the GET that shows it again, for the language switch. */
  switchUrl?: string;
  [key: string]: unknown;
}

export interface BookingPayload {
  screen: BookingScreenName;
  locale: Locale;
  /** The languages the switcher offers (PublicLocale::supported()); English and Arabic when absent. */
  locales?: Locale[];
  dir: 'ltr' | 'rtl';
  turnstile_enabled: boolean;
  turnstile_site_key: string;
  props: BookingProps;
}
