/**
 * Resolves an icon by the name a backend payload carries: categories and help topics use
 * PascalCase (`"Car"`), notifications kebab case (`"shield-alert"`).
 *
 * Every icon comes from the glyph registry, never from lucide at runtime, so a library update
 * cannot redraw a live page. A name the design draws maps to the reference glyph, a name the
 * design lacks to its registered fallback (scripts/icons/lucide-map.json holds both lists and a
 * test keeps this table in line with them). Any other name shows `Layers`.
 */
import {
  AlertCircleIcon,
  BellIcon,
  BooksTileIcon,
  CarsTileIcon,
  ClockExpiredIcon,
  ClockIcon,
  ClothesTileIcon,
  DownloadIcon,
  ElectronicsTileIcon,
  FactoryIcon,
  FlagReportIcon,
  HeadsetSupportIcon,
  HomeGardenTileIcon,
  InboxIcon,
  JobsTileIcon,
  LayersIcon,
  LeisureTileIcon,
  LockIcon,
  MegaphoneIcon,
  PackageCheckIcon,
  PetsTileIcon,
  RealEstateTileIcon,
  ServicesTileIcon,
  ShieldAlertIcon,
  ShieldIcon,
  ShoppingBagIcon,
  SparklesIcon,
  StarIcon,
  TagIcon,
  VerifiedBadgeIcon,
  WalletIcon,
  XCircleFailIcon,
} from '@/components/design-system/icons';
import type { GlyphProps, IconGlyph } from '@/components/design-system/icons';

interface Props extends Omit<GlyphProps, 'name'> {
  /** Icon name resolved at render time (e.g. "Car", "Home", "shield-alert"). */
  name: string | null | undefined;
}

/** API icon name -> glyph. Comments say where each one comes from. */
export const KNOWN_ICONS: Readonly<Record<string, IconGlyph>> = {
  // Category seeds: the design's category tiles (categoryIcons in lucide-map.json), Factory is a fallback
  Bike: LeisureTileIcon,
  Briefcase: JobsTileIcon,
  Car: CarsTileIcon,
  Factory: FactoryIcon,
  Home: RealEstateTileIcon,
  PawPrint: PetsTileIcon,
  Shirt: ClothesTileIcon,
  Smartphone: ElectronicsTileIcon,
  Sofa: HomeGardenTileIcon,
  Wrench: ServicesTileIcon,
  // Help topic seeds and the help pages' default: BookOpen, ShoppingBag, Tag are design glyphs; the rest fallbacks
  BookOpen: BooksTileIcon,
  Lock: LockIcon,
  Shield: ShieldIcon,
  ShoppingBag: ShoppingBagIcon,
  Sparkles: SparklesIcon,
  Tag: TagIcon,
  // Notification types: design glyphs except Download, Inbox, Megaphone, PackageCheck and ShieldAlert
  Alert: AlertCircleIcon,
  BadgeCheck: VerifiedBadgeIcon,
  BellRing: BellIcon,
  CircleX: XCircleFailIcon,
  Clock: ClockIcon,
  ClockAlert: ClockExpiredIcon,
  Download: DownloadIcon,
  Flag: FlagReportIcon,
  Inbox: InboxIcon,
  LifeBuoy: HeadsetSupportIcon,
  Megaphone: MegaphoneIcon,
  PackageCheck: PackageCheckIcon,
  ShieldAlert: ShieldAlertIcon,
  Star: StarIcon,
  Wallet: WalletIcon,
};

/** "shield-alert" and "ShieldAlert" name the same icon. */
function pascalCase(name: string): string {
  return name.replace(/(^|-)([a-z0-9])/g, (_match, _dash, character: string) => character.toUpperCase());
}

export function DynamicIcon({ name, ...rest }: Props) {
  const key = name ? pascalCase(name) : '';
  const Glyph = (Object.hasOwn(KNOWN_ICONS, key) ? KNOWN_ICONS[key] : undefined) ?? LayersIcon;
  return <Glyph {...rest} />;
}
