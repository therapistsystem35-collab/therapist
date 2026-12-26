import { WriteArea } from '@/components/common/WriteArea';
import { useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { SectionNav, SectionNavLayout } from '@/components/common/SectionNav';
import { Building2Icon, CalendarDaysIcon, CalendarOffIcon, CircleUserIcon, Icon, MessagesSquareIcon, PlayIcon, ShieldCheckIcon, TagIcon } from '@/components/common/icons';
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
import { SETTINGS_SKIN } from './settings/settingsSkin';
import { resolveTab } from './settings/types';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n/t';

export function SettingsPage() {
  const settings = useSettings();
  usePageMeta({ title: t('physio.settings.settings') });

  return (
    <Page>
      {/* Production's header: 28px bold title, 0.93rem grey subtitle. */}
      <header className="-mb-2">
        <h1 className="text-[28px] leading-[35px] font-bold tracking-[-0.03em] text-foreground">{t('physio.settings.settings')}</h1>
        <p className="mt-[0.15rem] text-[0.93rem] leading-[1.5] text-[#6b7280] dark:text-muted-foreground">{t('physio.settings.manage_your_profile_appointments_exercise_library_categories_and')}</p>
      </header>
      <QueryBoundary query={settings} variant="form">
        {(payload) => <SettingsBody payload={payload} />}
      </QueryBoundary>
    </Page>
  );
}

const TAB_ICON: Record<string, typeof CircleUserIcon> = {
  profile: CircleUserIcon,
  practice: Building2Icon,
  booking: CalendarDaysIcon,
  reminders: MessagesSquareIcon,
  exercises: PlayIcon,
  categories: TagIcon,
  security: ShieldCheckIcon,
};

/** Title and hint of each tab, translated by tab key; a tab this does not know keeps the server's label and hint. */
function tabCopy(): Record<string, { title: string; hint: string }> {
  return {
    profile: { title: t('physio.settings.tab_profile'), hint: t('physio.settings.tab_profile_hint') },
    practice: { title: t('physio.settings.tab_practice'), hint: t('physio.settings.tab_practice_hint') },
    booking: { title: t('physio.settings.tab_booking'), hint: t('physio.settings.tab_booking_hint') },
    reminders: { title: t('physio.settings.tab_reminders'), hint: t('physio.settings.tab_reminders_hint') },
    exercises: { title: t('physio.settings.tab_exercises'), hint: t('physio.settings.tab_exercises_hint') },
    categories: { title: t('physio.settings.tab_categories'), hint: t('physio.settings.tab_categories_hint') },
    security: { title: t('physio.settings.tab_security'), hint: t('physio.settings.tab_security_hint') },
  };
}

function SettingsBody({ payload }: { payload: SettingsPayload }) {
  const [params, setParams] = useSearchParams();
  const active = resolveTab(params.get('section'), payload.tabs);

  function setTab(key: string) {
    if (key === active) return;
    const next = new URLSearchParams(params);
    next.set('section', key);
    setParams(next, { replace: true });
  }

  const copy = tabCopy();

  return (
    <SectionNavLayout
      nav={
        <SectionNav
          appearance="rail"
          label={t('physio.settings.settings_sections')}
          value={active}
          onChange={setTab}
          items={payload.tabs.map((tab) => ({
            id: tab.key,
            label: copy[tab.key]?.title ?? tab.label,
            hint: copy[tab.key]?.hint ?? tab.hint,
            icon: TAB_ICON[tab.key] ? <Icon icon={TAB_ICON[tab.key]} size="md" /> : undefined,
          }))}
        />
      }
    >
      <div className={cn('min-w-0 w-full', active !== 'booking' && SETTINGS_SKIN)} data-tab={active} data-settings-skin={active === 'booking' ? undefined : ''}>
        {active === 'security' && (
          <Stack gap="3">
            {/* The password stays changeable when read only. */}
            <PasswordForm />
            <WriteArea><DevicesPanel devices={payload.devices} /></WriteArea>
          </Stack>
        )}
        {active === 'reminders' && payload.reminders && <WriteArea><RemindersForm reminders={payload.reminders} therapistName={`${payload.profile.first_name} ${payload.profile.last_name}`.trim()} /></WriteArea>}
        {active === 'practice' && (
          <WriteArea>
            <Stack gap="3">
              <LocationsPanel locations={payload.locations} reminders={payload.reminders_enabled} />
              <PracticeForm payload={payload} />
            </Stack>
          </WriteArea>
        )}
        {active === 'booking' && payload.booking_enabled && (payload.booking_paused ? (
          <div data-booking-paused>
            <Alert tone="warning" icon={CalendarOffIcon} title={t('physio.settings.booking_paused_title')}>
              {t('physio.settings.booking_paused_lead')}
            </Alert>
          </div>
        ) : <BookingPanel />)}
        {active === 'profile' && <WriteArea><ProfileForm payload={payload} /></WriteArea>}
        {active === 'exercises' && <WriteArea><LibraryPanel enabled={payload.library_enabled} /></WriteArea>}
        {active === 'categories' && <CategoriesPanel />}
      </div>
    </SectionNavLayout>
  );
}
