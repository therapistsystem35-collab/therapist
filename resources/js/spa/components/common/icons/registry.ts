import {
  ArchiveIcon,
  ArrowRightIcon,
  ArrowUpRightIcon,
  BanIcon,
  BanknoteIcon,
  BellIcon,
  BellOffIcon,
  BookmarkIcon,
  BookOpenIcon,
  Building2Icon,
  CalendarDaysIcon,
  CalendarIcon,
  ChartColumnBigIcon,
  ChartColumnIcon,
  ChartPieIcon,
  CheckIcon,
  ChevronDownIcon,
  ChevronLeftIcon,
  ChevronRightIcon,
  CircleCheckIcon,
  CircleHelpIcon,
  CirclePlayIcon,
  CircleUserIcon,
  ClipboardCheckIcon,
  ClipboardListIcon,
  ClockIcon,
  Columns3Icon,
  CopyIcon,
  CpuIcon,
  CreditCardIcon,
  DatabaseIcon,
  DownloadIcon,
  EllipsisVerticalIcon,
  EyeIcon,
  FileChartColumnIcon,
  FileIcon,
  FileTextIcon,
  FlaskConicalIcon,
  FolderIcon,
  FolderOpenIcon,
  GiftIcon,
  HeartIcon,
  HouseIcon,
  ImageIcon,
  InboxIcon,
  InfoIcon,
  KeyIcon,
  LayersIcon,
  LayoutGridIcon,
  LockIcon,
  MapPinIcon,
  MegaphoneIcon,
  MenuIcon,
  MessagesSquareIcon,
  NewspaperIcon,
  PencilIcon,
  PhoneIcon,
  PhoneOffIcon,
  PhoneOutgoingIcon,
  PlusIcon,
  PrinterIcon,
  ReceiptTextIcon,
  RefreshCwIcon,
  ScissorsIcon,
  SearchIcon,
  SendIcon,
  SettingsIcon,
  ShieldAlertIcon,
  ShieldCheckIcon,
  SignalIcon,
  SparklesIcon,
  SquarePenIcon,
  TagIcon,
  Trash2Icon,
  TriangleAlertIcon,
  CircleAlertIcon,
  UnlinkIcon,
  UploadIcon,
  UserIcon,
  UserMinusIcon,
  UserPlusIcon,
  UsersIcon,
  UsersRoundIcon,
  XIcon,
  ZapIcon,
  type LucideIcon,
} from 'lucide-react';
import { BookmarkSolidIcon, MapPinSolidIcon } from './solid';

export type IconComponent = LucideIcon;

/**
 * Icons reachable by name. Keys are the Heroicons names, so the stored
 * `heroicon-o-{key}` from the shell payload (SpaShellBuilder) resolves without a
 * backend change. Static JSX imports the component from `components/common/icons` instead.
 */
export const OUTLINE_ICONS = {
  'archive-box': ArchiveIcon,
  'arrow-down-tray': DownloadIcon,
  'arrow-path': RefreshCwIcon,
  'arrow-right': ArrowRightIcon,
  'arrow-up-right': ArrowUpRightIcon,
  'arrow-up-tray': UploadIcon,
  banknotes: BanknoteIcon,
  'no-symbol': BanIcon,
  'bars-3': MenuIcon,
  beaker: FlaskConicalIcon,
  bell: BellIcon,
  'bell-slash': BellOffIcon,
  bolt: ZapIcon,
  bookmark: BookmarkIcon,
  'book-open': BookOpenIcon,
  'building-office-2': Building2Icon,
  calendar: CalendarIcon,
  'calendar-days': CalendarDaysIcon,
  'chart-bar': ChartColumnIcon,
  'chart-bar-square': ChartColumnBigIcon,
  'chart-pie': ChartPieIcon,
  check: CheckIcon,
  'chat-bubble-left-right': MessagesSquareIcon,
  'check-circle': CircleCheckIcon,
  'chevron-down': ChevronDownIcon,
  'chevron-left': ChevronLeftIcon,
  'chevron-right': ChevronRightIcon,
  'circle-stack': DatabaseIcon,
  'clipboard-document-check': ClipboardCheckIcon,
  'clipboard-document-list': ClipboardListIcon,
  clock: ClockIcon,
  'cog-6-tooth': SettingsIcon,
  'cpu-chip': CpuIcon,
  'credit-card': CreditCardIcon,
  document: FileIcon,
  'document-chart-bar': FileChartColumnIcon,
  'document-duplicate': CopyIcon,
  'document-text': FileTextIcon,
  'ellipsis-vertical': EllipsisVerticalIcon,
  'exclamation-circle': CircleAlertIcon,
  'exclamation-triangle': TriangleAlertIcon,
  eye: EyeIcon,
  folder: FolderIcon,
  'folder-open': FolderOpenIcon,
  gift: GiftIcon,
  heart: HeartIcon,
  home: HouseIcon,
  'inbox-stack': InboxIcon,
  'information-circle': InfoIcon,
  key: KeyIcon,
  'link-slash': UnlinkIcon,
  'lock-closed': LockIcon,
  'magnifying-glass': SearchIcon,
  'map-pin': MapPinIcon,
  megaphone: MegaphoneIcon,
  newspaper: NewspaperIcon,
  'paper-airplane': SendIcon,
  pencil: PencilIcon,
  'pencil-square': SquarePenIcon,
  phone: PhoneIcon,
  'phone-arrow-up-right': PhoneOutgoingIcon,
  'phone-x-mark': PhoneOffIcon,
  photo: ImageIcon,
  'play-circle': CirclePlayIcon,
  plus: PlusIcon,
  printer: PrinterIcon,
  'question-mark-circle': CircleHelpIcon,
  'receipt-percent': ReceiptTextIcon,
  'rectangle-stack': LayersIcon,
  scissors: ScissorsIcon,
  'shield-check': ShieldCheckIcon,
  'shield-exclamation': ShieldAlertIcon,
  signal: SignalIcon,
  sparkles: SparklesIcon,
  'squares-2x2': LayoutGridIcon,
  tag: TagIcon,
  trash: Trash2Icon,
  user: UserIcon,
  'user-circle': CircleUserIcon,
  'user-group': UsersRoundIcon,
  'user-minus': UserMinusIcon,
  'user-plus': UserPlusIcon,
  users: UsersIcon,
  'view-columns': Columns3Icon,
  'x-mark': XIcon,
} as const satisfies Record<string, IconComponent>;

export const SOLID_ICONS = {
  bookmark: BookmarkSolidIcon,
  'map-pin': MapPinSolidIcon,
} as const satisfies Record<string, IconComponent>;

export type IconName = keyof typeof OUTLINE_ICONS;
export const ICON_NAMES = Object.keys(OUTLINE_ICONS) as IconName[];

const FALLBACK_ICON: IconComponent = CircleHelpIcon;

function lookup(name: string): IconComponent | undefined {
  if (name.startsWith('heroicon-s-')) {
    return (SOLID_ICONS as Record<string, IconComponent>)[name.slice('heroicon-s-'.length)];
  }
  const key = name.startsWith('heroicon-o-') ? name.slice('heroicon-o-'.length) : name;
  return (OUTLINE_ICONS as Record<string, IconComponent>)[key];
}

/**
 * Resolves a name that arrives at runtime (shell payload, API rows).
 * Accepts `bell`, `heroicon-o-bell` or `heroicon-s-map-pin`.
 */
export function resolveIcon(name: string | null | undefined): IconComponent | null {
  if (!name) {
    return null;
  }
  const icon = lookup(name);
  if (icon) {
    return icon;
  }
  if (import.meta.env.DEV) {
    console.warn(`[icons] Unknown icon "${name}". Add it to components/common/icons/registry.ts.`);
  }
  return FALLBACK_ICON;
}
