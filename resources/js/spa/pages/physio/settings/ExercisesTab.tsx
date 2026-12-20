import { ButtonLink } from '@/components/common/Button';
import { SettingsCard } from '@/components/common/SettingsCard';
import { Stack } from '@/components/common/layout/layout';
import { SettingsFact, SettingsFacts, SettingsSwitchRow } from '@/components/common/settings/SettingsRows';
import { useSetDefaultLibrary } from '../../../lib/api/physio/settings';
import { t } from '@/lib/i18n/t';

export function LibraryPanel({ enabled }: { enabled: boolean }) {
  const toggle = useSetDefaultLibrary();

  return (
    <Stack gap="3">
      <SettingsCard title={t('physio.settings_exercises_tab.exercise_library')} description={t('physio.settings_exercises_tab.choose_which_exercises_appear_when_you')}>
        <SettingsSwitchRow
          title={t('physio.settings_exercises_tab.use_the_default_exercise_library')}
          description={t('physio.settings_exercises_tab.show_the_built_in_exercises_alongside_your')}
          checked={enabled}
          disabled={toggle.isPending}
          onChange={(checked) => toggle.mutate(checked)}
        />
      </SettingsCard>
      <SettingsCard
        title={t('physio.settings_exercises_tab.how_it_works')}
        description={t('physio.settings_exercises_tab.what_the_switch_changes_and_what_it_never')}
        actions={<ButtonLink to="/physio-dashboard/exercises" variant="tinted" size="record">{t('physio.settings_exercises_tab.open_exercise_library')}</ButtonLink>}
      >
        <SettingsFacts>
          <SettingsFact label={t('physio.settings_exercises_tab.switched_off')}>{t('physio.settings_exercises_tab.default_exercises_are_hidden_from_your')}</SettingsFact>
          <SettingsFact label={t('physio.settings_exercises_tab.never_affected')}>{t('physio.settings_exercises_tab.your_own_exercises_and_existing_patient')}</SettingsFact>
          <SettingsFact label={t('physio.settings_exercises_tab.remembered')}>{t('physio.settings_exercises_tab.exercises_you_deactivated_one_by_one_stay')}</SettingsFact>
        </SettingsFacts>
      </SettingsCard>
    </Stack>
  );
}
