import { t } from '@/lib/i18n/t';
import { mark } from './profileLogic';
import { withNodes } from './withNodes';

export function GuardianBanner({ guardedName }: { guardedName: string }) {
  return <small>{withNodes(t('patient.profile_page.editing_profile', { name: mark('name') }), { name: <bdi dir="auto">{guardedName}</bdi> })}</small>;
}
