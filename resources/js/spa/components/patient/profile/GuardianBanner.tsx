import { UserGlyph } from '@/components/common/icons/custom/PatientProfileIcons';
import { t } from '@/lib/i18n/t';
import { guardianBannerClass } from './profileGuardianClasses';
import { mark } from './profileLogic';
import { withNodes } from './withNodes';

/** "You are editing Karim's profile": over the page while a guardian manages someone else's profile. */
export function GuardianBanner({ guardedName }: { guardedName: string }) {
  return (
    <div className={guardianBannerClass}>
      <UserGlyph size={15} />
      <span>{withNodes(t('patient.profile_page.editing_profile', { name: mark('name') }), { name: <bdi dir="auto">{guardedName}</bdi> })}</span>
    </div>
  );
}
