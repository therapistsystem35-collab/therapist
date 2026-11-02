import type { SVGProps } from 'react';
import { OUTLINE_ICONS, SOLID_ICONS, type HeroIcon } from './registry';
import { ICON_SIZE_CLASS, type IconSize } from './UiIcon';

/** Short names from `x-physio.icon`, mapped to the same Heroicons. */
const PHYSIO_ICONS = {
  'calendar-event': OUTLINE_ICONS['calendar-days'],
  'calendar-plus': OUTLINE_ICONS.calendar,
  'calendar-week': OUTLINE_ICONS.calendar,
  'chevron-left': OUTLINE_ICONS['chevron-left'],
  'chevron-right': OUTLINE_ICONS['chevron-right'],
  'chevron-down': OUTLINE_ICONS['chevron-down'],
  clock: OUTLINE_ICONS.clock,
  plus: OUTLINE_ICONS.plus,
  gift: OUTLINE_ICONS.gift,
  printer: OUTLINE_ICONS.printer,
  phone: OUTLINE_ICONS.phone,
  search: OUTLINE_ICONS['magnifying-glass'],
  'status-dot': OUTLINE_ICONS.signal,
  tag: OUTLINE_ICONS.tag,
  'map-pin': OUTLINE_ICONS['map-pin'],
  'map-pin-solid': SOLID_ICONS['map-pin'],
  'bars-3': OUTLINE_ICONS['bars-3'],
  'view-columns': OUTLINE_ICONS['view-columns'],
  bookmark: OUTLINE_ICONS.bookmark,
  'bookmark-solid': SOLID_ICONS.bookmark,
  building: OUTLINE_ICONS['building-office-2'],
  home: OUTLINE_ICONS.home,
  note: OUTLINE_ICONS['document-text'],
  user: OUTLINE_ICONS.user,
  'user-x': OUTLINE_ICONS['user-minus'],
  'dots-vertical': OUTLINE_ICONS['ellipsis-vertical'],
  settings: OUTLINE_ICONS['cog-6-tooth'],
  download: OUTLINE_ICONS['arrow-down-tray'],
  send: OUTLINE_ICONS['paper-airplane'],
  unlink: OUTLINE_ICONS['link-slash'],
  folder: OUTLINE_ICONS.folder,
  'folder-open': OUTLINE_ICONS['folder-open'],
  'heart-monitor': OUTLINE_ICONS.heart,
  scissors: OUTLINE_ICONS.scissors,
  activity: OUTLINE_ICONS.bolt,
  'chart-bar': OUTLINE_ICONS['chart-bar'],
  files: OUTLINE_ICONS['document-duplicate'],
  'file-text': OUTLINE_ICONS['document-text'],
  photo: OUTLINE_ICONS.photo,
  pencil: OUTLINE_ICONS.pencil,
  'info-circle': OUTLINE_ICONS['information-circle'],
  lock: OUTLINE_ICONS['lock-closed'],
  key: OUTLINE_ICONS.key,
  'phone-off': OUTLINE_ICONS['phone-x-mark'],
  'shield-off': OUTLINE_ICONS['shield-exclamation'],
  check: OUTLINE_ICONS.check,
  eye: OUTLINE_ICONS.eye,
  trash: OUTLINE_ICONS.trash,
  'archive-box': OUTLINE_ICONS['archive-box'],
  'arrow-path': OUTLINE_ICONS['arrow-path'],
  'x-mark': OUTLINE_ICONS['x-mark'],
  'arrow-right': OUTLINE_ICONS['arrow-right'],
  document: OUTLINE_ICONS.document,
  upload: OUTLINE_ICONS['arrow-up-tray'],
  sparkles: OUTLINE_ICONS.sparkles,
  'exclamation-triangle': OUTLINE_ICONS['exclamation-triangle'],
  'numbered-circle': OUTLINE_ICONS['clipboard-document-list'],
  bell: OUTLINE_ICONS.bell,
  'bell-slash': OUTLINE_ICONS['bell-slash'],
} as const satisfies Record<string, HeroIcon>;

export type PhysioIconName = keyof typeof PHYSIO_ICONS;

type PhysioIconProps = Omit<SVGProps<SVGSVGElement>, 'className' | 'style' | 'ref'> & {
  name: PhysioIconName;
  size?: IconSize;
};

/** Physio short-name icon (`<x-physio.icon name>`). */
export function PhysioIcon({ name, size = 'md', ...rest }: PhysioIconProps) {
  const Component = PHYSIO_ICONS[name];
  return <Component aria-hidden="true" {...rest} className={`shrink-0 ${ICON_SIZE_CLASS[size]}`} />;
}
