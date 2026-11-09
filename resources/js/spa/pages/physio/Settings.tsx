import { useSearchParams } from 'react-router-dom';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { SectionNav } from '@/components/common/SectionNav';
import { BellIcon, CalendarDaysIcon, CircleUserIcon, Icon, LayersIcon, LockIcon, SlidersHorizontalIcon, TagIcon } from '@/components/common/icons';
import { useSettings, type SettingsPayload } from '../../lib/api/physio/settings';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { BookingPanel } from './settings/BookingTab';
import { CategoriesPanel } from './settings/CategoriesTab';
import { LibraryPanel } from './settings/ExercisesTab';
import { LocationsPanel } from './settings/LocationsPanel';
import { PracticeForm } from './settings/PracticeTab';
import { ProfileForm } from './settings/ProfileTab';
import { RemindersForm } from './settings/RemindersTab';
import { DevicesPanel, PasswordForm } from './settings/SecurityTab';
import { resolveTab } from './settings/types';
import { t } from '@/lib/i18n/t';

export function SettingsPage() {
  const settings = useSettings();
  usePageMeta({ title: t('physio.settings.settings') });

  return (
    <Page>
      <QueryBoundary query={settings} variant="form">
        {(payload) => <SettingsBody payload={payload} />}
      </QueryBoundary>
    </Page>
  );
}

const TAB_ICON: Record<string, typeof LockIcon> = {
  profile: CircleUserIcon,
  security: LockIcon,
  reminders: BellIcon,
  practice: SlidersHorizontalIcon,
  booking: CalendarDaysIcon,
  exercises: LayersIcon,
  categories: TagIcon,
};

function SettingsBody({ payload }: { payload: SettingsPayload }) {
  const [params, setParams] = useSearchParams();
  const active = resolveTab(params.get('section'), payload.tabs);

  function setTab(key: string) {
    const next = new URLSearchParams(params);
    next.set('section', key);
    setParams(next, { replace: true });
  }

  return (
    <div className="grid items-start gap-6 md:grid-cols-[16rem_minmax(0,1fr)]">
      <SectionNav
        label={t('physio.settings.settings_sections')}
        value={active}
        onChange={setTab}
        items={payload.tabs.map((tab) => ({
          id: tab.key,
          label: tab.label,
          icon: TAB_ICON[tab.key] ? <Icon icon={TAB_ICON[tab.key]} size="md" /> : undefined,
        }))}
      />
      <div className="min-w-0 max-w-4xl" data-tab={active}>
        {active === 'security' && (
          <Stack gap="6">
            <PasswordForm />
            <DevicesPanel devices={payload.devices} />
          </Stack>
        )}
        {active === 'reminders' && payload.reminders && <RemindersForm reminders={payload.reminders} />}
        {active === 'practice' && (
          <Stack gap="6">
            <PracticeForm payload={payload} />
            <LocationsPanel locations={payload.locations} reminders={payload.reminders_enabled} countries={payload.phone_countries} />
          </Stack>
        )}
        {active === 'booking' && payload.booking_enabled && <BookingPanel />}
        {active === 'profile' && <ProfileForm payload={payload} />}
        {active === 'exercises' && <LibraryPanel enabled={payload.library_enabled} />}
        {active === 'categories' && <CategoriesPanel />}
      </div>
    </div>
  );
}
