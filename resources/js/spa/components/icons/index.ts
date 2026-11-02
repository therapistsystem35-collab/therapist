/**
 * The one place the SPA gets icons from. Heroicons only: outline by default,
 * solid through the `*SolidIcon` names below.
 */
export * from '@heroicons/react/24/outline';
export { BookmarkIcon as BookmarkSolidIcon, MapPinIcon as MapPinSolidIcon } from '@heroicons/react/24/solid';

export { ICON_NAMES, OUTLINE_ICONS, SOLID_ICONS, resolveIcon } from './registry';
export type { HeroIcon, IconName, SolidIconName } from './registry';
export { ICON_SIZE_CLASS, Icon, UiIcon } from './UiIcon';
export type { IconSize } from './UiIcon';
export { PhysioIcon } from './PhysioIcon';
export type { PhysioIconName } from './PhysioIcon';
