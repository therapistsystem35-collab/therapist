import type { ReactNode } from 'react';
import { BookingPage } from './BookingFlow';

/** /booking/{token}, /booking/{token}/change and /booking/{token}/cancel/{kind}: the same booking page, on its manage screens. */
export function BookingManage(): ReactNode {
  return <BookingPage />;
}
