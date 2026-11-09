import { forwardRef } from 'react';
import { BookmarkIcon, MapPinIcon, PinIcon, type LucideIcon, type LucideProps } from 'lucide-react';

/** Lucide has no solid set: the "on" state of a toggle is the outline glyph filled with currentColor. */
function filled(Glyph: LucideIcon, displayName: string): LucideIcon {
  const Filled = forwardRef<SVGSVGElement, Omit<LucideProps, 'ref'>>((props, ref) => <Glyph ref={ref} fill="currentColor" {...props} />);
  Filled.displayName = displayName;
  return Filled;
}

export const MapPinSolidIcon = filled(MapPinIcon, 'MapPinSolidIcon');
export const PinSolidIcon = filled(PinIcon, 'PinSolidIcon');
export const BookmarkSolidIcon = filled(BookmarkIcon, 'BookmarkSolidIcon');
