import { ButtonLink } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
import { Switch } from '@/components/common/Switch';
import { Text } from '@/components/common/Text';
import { Stack } from '@/components/common/layout/layout';
import { useSetDefaultLibrary } from '../../../lib/api/physio/settings';
import { t } from '@/lib/i18n/t';

export function LibraryPanel({ enabled }: { enabled: boolean }) {
  const toggle = useSetDefaultLibrary();

  return (
    <>
      <SettingsSection stacked title={t('physio.settings_exercises_tab.exercise_library')} description={t('physio.settings_exercises_tab.choose_which_exercises_appear_when_you')}>
        <Stack gap="2">
          <Switch id="default-library" label={t('physio.settings_exercises_tab.use_the_default_exercise_library')} checked={enabled} disabled={toggle.isPending} onChange={(checked) => toggle.mutate(checked)} />
          <Text tone="muted">{t('physio.settings_exercises_tab.show_the_built_in_exercises_alongside_your')}</Text>
        </Stack>
      </SettingsSection>
      <SettingsSection stacked title={t('physio.settings_exercises_tab.how_it_works')} description={t('physio.settings_exercises_tab.what_the_switch_changes_and_what_it_never')}>
        <ul className="flex flex-col gap-2">
          <li><Text as="strong" weight="semibold">{t('physio.settings_exercises_tab.switched_off')}</Text>{t('physio.settings_exercises_tab.default_exercises_are_hidden_from_your')}</li>
          <li><Text as="strong" weight="semibold">{t('physio.settings_exercises_tab.never_affected')}</Text>{t('physio.settings_exercises_tab.your_own_exercises_and_existing_patient')}</li>
          <li><Text as="strong" weight="semibold">{t('physio.settings_exercises_tab.remembered')}</Text>{t('physio.settings_exercises_tab.exercises_you_deactivated_one_by_one_stay')}</li>
        </ul>
        <div className="flex w-full justify-end">
          <ButtonLink to="/physio-dashboard/exercises" variant="secondary">{t('physio.settings_exercises_tab.open_exercise_library')}</ButtonLink>
        </div>
      </SettingsSection>
    </>
  );
}
