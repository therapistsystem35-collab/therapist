import { useSearchParams } from 'react-router-dom';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Tabs } from '@/components/common/Tabs';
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
      <PageHeader title={t('physio.settings.settings')} subtitle={t('physio.settings.manage_your_profile_appointments_exercise_library_categories_and')} />
      <QueryBoundary query={settings} variant="form">
        {(payload) => <SettingsBody payload={payload} />}
      </QueryBoundary>
    </Page>
  );
}

function SettingsBody({ payload }: { payload: SettingsPayload }) {
  const [params, setParams] = useSearchParams();
  const active = resolveTab(params.get('section'), payload.tabs);

  function setTab(key: string) {
    const next = new URLSearchParams(params);
    next.set('section', key);
    setParams(next, { replace: true });
  }

  return (
    <Tabs
      label={t('physio.settings.settings_sections')}
      value={active}
      onChange={setTab}
      tabs={payload.tabs.map((tab) => ({ id: tab.key, label: tab.label, hint: tab.hint }))}
    >
      <div data-tab={active}>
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
    </Tabs>
  );
}
