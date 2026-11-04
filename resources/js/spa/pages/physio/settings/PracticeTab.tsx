import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Button } from '@/components/common/Button';
import { SettingsSection } from '@/components/common/SettingsSection';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';
import type { SettingsPayload } from './types';
import { Meter } from '@/components/common/Meter';
import { t } from '@/lib/i18n/t';

export function PracticeForm({ payload }: { payload: SettingsPayload }) {
  const client = useQueryClient();
  const [rate, setRate] = useState(payload.lbp_rate);
  const [timezone, setTimezone] = useState(payload.timezone);
  const [rateError, setRateError] = useState('');
  const [zoneError, setZoneError] = useState('');
  const saveRate = useMutation({
    mutationFn: async () => api.put('/physio/settings/currency', { lbp_rate: rate }),
    onSuccess: async () => {
      setRateError('');
      toast({ title: 'Currency saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setRateError(axiosFieldErrors(error).lbp_rate || axiosMessage(error)),
  });
  const saveZone = useMutation({
    mutationFn: async () => api.put('/physio/settings/timezone', { timezone }),
    onSuccess: async () => {
      setZoneError('');
      toast({ title: 'Practice time zone saved', status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setZoneError(axiosFieldErrors(error).timezone || axiosMessage(error)),
  });

  return (
    <>
      <SettingsSection title={t('physio.settings_practice_tab.currency')} description={t('physio.settings_practice_tab.used_to_convert_usd_amounts_to_lebanese')}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveRate.mutate(); }}>
          <div>
            <label htmlFor="settings-lbp-rate">{t('physio.settings_practice_tab.lbp_rate')}<span>*</span></label>
            <div>
              <div>
                <span aria-hidden="true">{t('physio.settings_practice_tab.n1_usd')}</span>
                <Input id="settings-lbp-rate" required inputMode="numeric" placeholder={t('physio.settings_practice_tab.e_g_89_500')} value={rate} onChange={(event) => setRate(event.target.value)} />
                <span aria-hidden="true">{t('physio.settings_practice_tab.l_l')}</span>
              </div>
              <Button variant="primary" type="submit" disabled={saveRate.isPending} busy={saveRate.isPending} busyLabel="Saving…">{t('physio.settings_practice_tab.save_rate')}</Button>
            </div>
            {rateError && <span role="alert">{rateError}</span>}
          </div>
        </form>
      </SettingsSection>
      <SettingsSection title={t('physio.settings_practice_tab.time_zone')} description={t('physio.settings_practice_tab.sets_when_reminders_are_sent')}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveZone.mutate(); }}>
          <div>
            <label htmlFor="settings-timezone">{t('physio.settings_practice_tab.practice_time_zone')}<span>*</span></label>
            <div>
              <div>
                <Select id="settings-timezone" required value={timezone} onChange={(event) => setTimezone(event.target.value)}>
                  {Object.entries(payload.timezones).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
                </Select>
              </div>
              <Button variant="primary" type="submit" disabled={saveZone.isPending} busy={saveZone.isPending} busyLabel="Saving…">{t('physio.settings_practice_tab.save_time_zone')}</Button>
            </div>
            {zoneError && <span role="alert">{zoneError}</span>}
            <p>{t('physio.settings_practice_tab.appointments_and_reminders_are_scheduled_in')}</p>
          </div>
        </form>
      </SettingsSection>
      {payload.storage && (
        <SettingsSection title={t('physio.settings_practice_tab.storage')} description={t('physio.settings_practice_tab.patient_files_and_documents_uploaded_to_your')}>
          <div>
            <div>
              <div>
                <div>
                  <span>{payload.storage.used_label}</span>
                  <span>{payload.storage.used_percent}%</span>
                </div>
                <Meter value={payload.storage.used_percent} label={t('physio.settings_practice_tab.storage_used')} />
              </div>
              <div><span>{payload.storage.status.toUpperCase()}</span></div>
            </div>
            <div>
              <div><p>{t('physio.settings_practice_tab.used')}</p><p>{payload.storage.used_compact}</p></div>
              <div><p>{t('physio.settings_practice_tab.files')}</p><p>{payload.storage.file_count.toLocaleString()}</p></div>
              <div><p>{t('physio.settings_practice_tab.remaining')}</p><p>{payload.storage.remaining_label}</p></div>
            </div>
            {payload.storage.status === 'warning' && <div>{t('physio.settings_practice_tab.you_are_approaching_your_storage_limit')}</div>}
            {payload.storage.status === 'full' && <div>{t('physio.settings_practice_tab.your_storage_is_full_new_file_uploads_are')}</div>}
          </div>
        </SettingsSection>
      )}
    </>
  );
}
