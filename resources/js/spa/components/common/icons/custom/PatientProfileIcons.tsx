/**
 * The inline heroicons the production profile page draws (resources/views/filament/patient/pages/profile.blade.php):
 * same paths, sizes and stroke widths, so the page matches it pixel for pixel.
 */
type IconProps = { size: number; strokeWidth: number; paths: string[] };

function Svg({ size, strokeWidth, paths }: IconProps) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={strokeWidth} aria-hidden="true">
      {paths.map((d) => (
        <path key={d} strokeLinecap="round" strokeLinejoin="round" d={d} />
      ))}
    </svg>
  );
}

const USER =
  'M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z';
const LOCK =
  'M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z';
const EYE = [
  'M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z',
  'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
];
const EYE_SLASH = [
  'M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88',
];

export const UserGlyph = ({ size, strokeWidth = 1.5 }: { size: number; strokeWidth?: number }) => <Svg size={size} strokeWidth={strokeWidth} paths={[USER]} />;
export const LockGlyph = ({ size }: { size: number }) => <Svg size={size} strokeWidth={1.5} paths={[LOCK]} />;
export const EyeGlyph = () => <Svg size={16} strokeWidth={1.5} paths={EYE} />;
export const EyeSlashGlyph = () => <Svg size={16} strokeWidth={1.5} paths={EYE_SLASH} />;
export const CheckGlyph = () => <Svg size={16} strokeWidth={2.5} paths={['m4.5 12.75 6 6 9-13.5']} />;
export const ChevronRightGlyph = () => <Svg size={18} strokeWidth={2} paths={['m9 18 6-6-6-6']} />;
export const CloseGlyph = () => <Svg size={18} strokeWidth={2} paths={['M18 6 6 18M6 6l12 12']} />;
export const ChevronDownGlyph = () => <Svg size={16} strokeWidth={2} paths={['m6 9 6 6 6-6']} />;
export const ThemeCheckGlyph = () => <Svg size={16} strokeWidth={2.4} paths={['M20 6 9 17l-5-5']} />;
