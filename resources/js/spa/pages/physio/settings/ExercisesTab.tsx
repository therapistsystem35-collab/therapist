import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '@/components/common/Checkbox';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { PanelLink } from '../../../lib/navigation/PanelLink';
import { toast } from '../../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

export function LibraryPanel({ enabled }: { enabled: boolean }) {
  const client = useQueryClient();
  const toggle = useMutation({
    mutationFn: async (next: boolean) => api.put('/physio/settings/library', { enabled: next }),
    onSuccess: async (_result, next) => {
      toast({ title: next ? t('physio.settings_exercises_tab.default_exercise_library_turned_on') : t('physio.settings_exercises_tab.default_exercise_library_turned_off'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.settings_exercises_tab.could_not_update_the_library'), status: 'danger' }),
  });

  return (
    <>
      <SettingsSection title={t('physio.settings_exercises_tab.exercise_library')} description={t('physio.settings_exercises_tab.choose_which_exercises_appear_when_you')}>
        <div className="flex items-center justify-between gap-4">
          <div>
            <p id="default-library-label">{t('physio.settings_exercises_tab.use_the_default_exercise_library')}</p>
            <p id="default-library-help">{t('physio.settings_exercises_tab.show_the_built_in_exercises_alongside_your')}</p>
          </div>
          <label>
            <Checkbox role="switch" aria-labelledby="default-library-label" aria-describedby="default-library-help" checked={enabled} disabled={toggle.isPending} onCheckedChange={(checked) => toggle.mutate(checked)} />
          </label>
        </div>
      </SettingsSection>
      <SettingsSection title={t('physio.settings_exercises_tab.how_it_works')} description={t('physio.settings_exercises_tab.what_the_switch_changes_and_what_it_never')}>
        <ul className="flex flex-col gap-2">
          <li><span>{t('physio.settings_exercises_tab.switched_off')}</span>{t('physio.settings_exercises_tab.default_exercises_are_hidden_from_your')}</li>
          <li><span>{t('physio.settings_exercises_tab.never_affected')}</span>{t('physio.settings_exercises_tab.your_own_exercises_and_existing_patient')}</li>
          <li><span>{t('physio.settings_exercises_tab.remembered')}</span>{t('physio.settings_exercises_tab.exercises_you_deactivated_one_by_one_stay')}</li>
        </ul>
        <div>
          <PanelLink to="/physio-dashboard/exercises"><span>{t('physio.settings_exercises_tab.open_exercise_library')}</span></PanelLink>
        </div>
      </SettingsSection>
    </>
  );
}
