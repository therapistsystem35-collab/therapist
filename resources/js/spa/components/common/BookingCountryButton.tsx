import { useState, type ReactNode } from 'react';
import { ChevronDownIcon } from '@/components/common/icons';
import type { PhoneCountryOption } from '@/lib/phone';
import { bookingCountryButtonClass, bookingFlagClass } from '@/lib/booking/classes';

/** A flag from the CDN; when it cannot load (offline, in-app browsers) the country code stands in, so the button never shows a gap. */
function CountryFlag({ option }: { option: PhoneCountryOption | null }): ReactNode {
  const [failed, setFailed] = useState(false);

  return (
    <span className={bookingFlagClass} aria-hidden="true" data-country-flag>
      {option?.flag && !failed ? <img src={option.flag} alt="" width={24} height={18} decoding="async" onError={() => setFailed(true)} /> : <span>{option?.iso}</span>}
    </span>
  );
}

/** The closed country picker of the booking details form: flag and dial code on a light button. */
export function BookingCountryButton({ option, label, onOpen, loading = false }: { option: PhoneCountryOption | null; label: string; onOpen?: () => void; loading?: boolean }): ReactNode {
  return (
    <button
      type="button"
      className={bookingCountryButtonClass}
      id="country"
      aria-label={`${label}: ${option?.name ?? ''} +${option?.dial ?? ''}`}
      aria-haspopup="listbox"
      aria-expanded="false"
      aria-busy={loading ? 'true' : undefined}
      onClick={onOpen}
      data-country-open
    >
      <CountryFlag key={option?.iso} option={option} />
      <span className="tabular-nums" data-country-dial>
        +{option?.dial}
      </span>
      <ChevronDownIcon className="size-4 flex-none text-tl-muted" aria-hidden="true" />
    </button>
  );
}
