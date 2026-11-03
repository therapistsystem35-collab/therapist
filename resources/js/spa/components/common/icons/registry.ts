import {
  ArchiveBoxIcon,
  ArrowDownTrayIcon,
  ArrowPathIcon,
  ArrowRightIcon,
  ArrowUpRightIcon,
  ArrowUpTrayIcon,
  BanknotesIcon,
  Bars3Icon,
  BeakerIcon,
  BellIcon,
  BellSlashIcon,
  BoltIcon,
  BookmarkIcon,
  BuildingOffice2Icon,
  CalendarDaysIcon,
  CalendarIcon,
  ChartBarIcon,
  ChartBarSquareIcon,
  ChartPieIcon,
  CheckCircleIcon,
  CheckIcon,
  ChevronDownIcon,
  ChevronLeftIcon,
  ChevronRightIcon,
  CircleStackIcon,
  ClipboardDocumentCheckIcon,
  ClipboardDocumentListIcon,
  ClockIcon,
  Cog6ToothIcon,
  CpuChipIcon,
  CreditCardIcon,
  DocumentChartBarIcon,
  DocumentDuplicateIcon,
  DocumentIcon,
  DocumentTextIcon,
  EllipsisVerticalIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  EyeIcon,
  FolderIcon,
  FolderOpenIcon,
  GiftIcon,
  HeartIcon,
  HomeIcon,
  InboxStackIcon,
  InformationCircleIcon,
  KeyIcon,
  LinkSlashIcon,
  LockClosedIcon,
  MagnifyingGlassIcon,
  MapPinIcon,
  MegaphoneIcon,
  NewspaperIcon,
  PaperAirplaneIcon,
  PencilIcon,
  PencilSquareIcon,
  PhoneArrowUpRightIcon,
  PhoneIcon,
  PhoneXMarkIcon,
  PhotoIcon,
  PlayCircleIcon,
  PlusIcon,
  PrinterIcon,
  QuestionMarkCircleIcon,
  ReceiptPercentIcon,
  RectangleStackIcon,
  ScissorsIcon,
  ShieldCheckIcon,
  ShieldExclamationIcon,
  SignalIcon,
  SparklesIcon,
  Squares2X2Icon,
  TagIcon,
  TrashIcon,
  UserCircleIcon,
  UserGroupIcon,
  UserIcon,
  UserMinusIcon,
  UserPlusIcon,
  UsersIcon,
  ViewColumnsIcon,
  XMarkIcon,
} from '@heroicons/react/24/outline';
import { BookmarkIcon as BookmarkSolidIcon, MapPinIcon as MapPinSolidIcon } from '@heroicons/react/24/solid';

export type HeroIcon = typeof BellIcon;

/**
 * Outline Heroicons reachable by name. Keys are the Heroicons names, so the
 * Filament form `heroicon-o-{key}` from the shell payload resolves here too.
 * Static JSX imports the component from `components/common/icons` instead.
 */
export const OUTLINE_ICONS = {
  'archive-box': ArchiveBoxIcon,
  'arrow-down-tray': ArrowDownTrayIcon,
  'arrow-path': ArrowPathIcon,
  'arrow-right': ArrowRightIcon,
  'arrow-up-right': ArrowUpRightIcon,
  'arrow-up-tray': ArrowUpTrayIcon,
  banknotes: BanknotesIcon,
  'bars-3': Bars3Icon,
  beaker: BeakerIcon,
  bell: BellIcon,
  'bell-slash': BellSlashIcon,
  bolt: BoltIcon,
  bookmark: BookmarkIcon,
  'building-office-2': BuildingOffice2Icon,
  calendar: CalendarIcon,
  'calendar-days': CalendarDaysIcon,
  'chart-bar': ChartBarIcon,
  'chart-bar-square': ChartBarSquareIcon,
  'chart-pie': ChartPieIcon,
  check: CheckIcon,
  'check-circle': CheckCircleIcon,
  'chevron-down': ChevronDownIcon,
  'chevron-left': ChevronLeftIcon,
  'chevron-right': ChevronRightIcon,
  'circle-stack': CircleStackIcon,
  'clipboard-document-check': ClipboardDocumentCheckIcon,
  'clipboard-document-list': ClipboardDocumentListIcon,
  clock: ClockIcon,
  'cog-6-tooth': Cog6ToothIcon,
  'cpu-chip': CpuChipIcon,
  'credit-card': CreditCardIcon,
  document: DocumentIcon,
  'document-chart-bar': DocumentChartBarIcon,
  'document-duplicate': DocumentDuplicateIcon,
  'document-text': DocumentTextIcon,
  'ellipsis-vertical': EllipsisVerticalIcon,
  'exclamation-circle': ExclamationCircleIcon,
  'exclamation-triangle': ExclamationTriangleIcon,
  eye: EyeIcon,
  folder: FolderIcon,
  'folder-open': FolderOpenIcon,
  gift: GiftIcon,
  heart: HeartIcon,
  home: HomeIcon,
  'inbox-stack': InboxStackIcon,
  'information-circle': InformationCircleIcon,
  key: KeyIcon,
  'link-slash': LinkSlashIcon,
  'lock-closed': LockClosedIcon,
  'magnifying-glass': MagnifyingGlassIcon,
  'map-pin': MapPinIcon,
  megaphone: MegaphoneIcon,
  newspaper: NewspaperIcon,
  'paper-airplane': PaperAirplaneIcon,
  pencil: PencilIcon,
  'pencil-square': PencilSquareIcon,
  phone: PhoneIcon,
  'phone-arrow-up-right': PhoneArrowUpRightIcon,
  'phone-x-mark': PhoneXMarkIcon,
  photo: PhotoIcon,
  'play-circle': PlayCircleIcon,
  plus: PlusIcon,
  printer: PrinterIcon,
  'question-mark-circle': QuestionMarkCircleIcon,
  'receipt-percent': ReceiptPercentIcon,
  'rectangle-stack': RectangleStackIcon,
  scissors: ScissorsIcon,
  'shield-check': ShieldCheckIcon,
  'shield-exclamation': ShieldExclamationIcon,
  signal: SignalIcon,
  sparkles: SparklesIcon,
  'squares-2x2': Squares2X2Icon,
  tag: TagIcon,
  trash: TrashIcon,
  user: UserIcon,
  'user-circle': UserCircleIcon,
  'user-group': UserGroupIcon,
  'user-minus': UserMinusIcon,
  'user-plus': UserPlusIcon,
  users: UsersIcon,
  'view-columns': ViewColumnsIcon,
  'x-mark': XMarkIcon,
} as const satisfies Record<string, HeroIcon>;

export const SOLID_ICONS = {
  bookmark: BookmarkSolidIcon,
  'map-pin': MapPinSolidIcon,
} as const satisfies Record<string, HeroIcon>;

export type IconName = keyof typeof OUTLINE_ICONS;
export type SolidIconName = keyof typeof SOLID_ICONS;

export const ICON_NAMES = Object.keys(OUTLINE_ICONS) as IconName[];

const FALLBACK_ICON: HeroIcon = QuestionMarkCircleIcon;

function lookup(name: string): HeroIcon | undefined {
  if (name.startsWith('heroicon-s-')) {
    return (SOLID_ICONS as Record<string, HeroIcon>)[name.slice('heroicon-s-'.length)];
  }
  const key = name.startsWith('heroicon-o-') ? name.slice('heroicon-o-'.length) : name;
  return (OUTLINE_ICONS as Record<string, HeroIcon>)[key];
}

/**
 * Resolves a name that arrives at runtime (shell payload, API rows).
 * Accepts `bell`, `heroicon-o-bell` or `heroicon-s-map-pin`.
 */
export function resolveIcon(name: string | null | undefined): HeroIcon | null {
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
