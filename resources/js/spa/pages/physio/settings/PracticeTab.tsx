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
import { Alert } from '@/components/common/Alert';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Field as KitField } from '@/components/common/Field';
import { Meter } from '@/components/common/Meter';
import { Text } from '@/components/common/Text';
import { Cluster, Stack } from '@/components/common/layout/layout';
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
      toast({ title: t('physio.settings_practice_tab.currency_saved'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setRateError(axiosFieldErrors(error).lbp_rate || axiosMessage(error)),
  });
  const saveZone = useMutation({
    mutationFn: async () => api.put('/physio/settings/timezone', { timezone }),
    onSuccess: async () => {
      setZoneError('');
      toast({ title: t('physio.settings_practice_tab.practice_time_zone_saved'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.settings });
    },
    onError: (error) => setZoneError(axiosFieldErrors(error).timezone || axiosMessage(error)),
  });

  const storage = payload.storage;

  return (
    <>
      <SettingsSection title={t('physio.settings_practice_tab.currency')} description={t('physio.settings_practice_tab.used_to_convert_usd_amounts_to_lebanese')}>
        <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveRate.mutate(); }}>
          <KitField
            id="settings-lbp-rate"
            label={t('physio.settings_practice_tab.lbp_rate')}
            required
            hint={`${t('physio.settings_practice_tab.n1_usd')} ${rate || '…'} ${t('physio.settings_practice_tab.l_l')}`}
            error={rateError || null}
          >
            <Input id="settings-lbp-rate" required inputMode="numeric" placeholder={t('physio.settings_practice_tab.e_g_89_500')} value={rate} onChange={(event) => setRate(event.target.value)} />
          </KitField>
          <Cluster>
            <Button variant="primary" type="submit" disabled={saveRate.isPending} busy={saveRate.isPending} busyLabel={t('physio.settings_practice_tab.saving')}>{t('physio.settings_practice_tab.save_rate')}</Button>
          </Cluster>
        </form>
      </SettingsSection>
      <SettingsSection title={t('physio.settings_practice_tab.time_zone')} description={t('physio.settings_practice_tab.sets_when_reminders_are_sent')}>
        <form className="flex flex-col gap-4" onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) saveZone.mutate(); }}>
          <KitField
            id="settings-timezone"
            label={t('physio.settings_practice_tab.practice_time_zone')}
            required
            hint={t('physio.settings_practice_tab.appointments_and_reminders_are_scheduled_in')}
            error={zoneError || null}
          >
            <Select id="settings-timezone" required value={timezone} onChange={(event) => setTimezone(event.target.value)}>
              {Object.entries(payload.timezones).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
            </Select>
          </KitField>
          <Cluster>
            <Button variant="primary" type="submit" disabled={saveZone.isPending} busy={saveZone.isPending} busyLabel={t('physio.settings_practice_tab.saving')}>{t('physio.settings_practice_tab.save_time_zone')}</Button>
          </Cluster>
        </form>
      </SettingsSection>
      {storage && (
        <SettingsSection title={t('physio.settings_practice_tab.storage')} description={t('physio.settings_practice_tab.patient_files_and_documents_uploaded_to_your')}>
          <Stack gap="3">
            <Cluster>
              <Text weight="medium">{storage.used_label}</Text>
              <Text tone="muted">{storage.used_percent}%</Text>
              <Badge tone={STORAGE_TONE[storage.status] ?? 'success'}>{storage.status.toUpperCase()}</Badge>
            </Cluster>
            <Meter value={storage.used_percent} label={t('physio.settings_practice_tab.storage_used')} valueText={`${storage.used_label} (${storage.used_percent}%)`} />
            <DescriptionList
              columns={3}
              items={[
                { label: t('physio.settings_practice_tab.used'), value: storage.used_compact },
                { label: t('physio.settings_practice_tab.files'), value: storage.file_count.toLocaleString() },
                { label: t('physio.settings_practice_tab.remaining'), value: storage.remaining_label },
              ]}
            />
            {storage.status === 'warning' && <Alert tone="warning">{t('physio.settings_practice_tab.you_are_approaching_your_storage_limit')}</Alert>}
            {storage.status === 'full' && <Alert tone="danger">{t('physio.settings_practice_tab.your_storage_is_full_new_file_uploads_are')}</Alert>}
          </Stack>
        </SettingsSection>
      )}
    </>
  );
}

const STORAGE_TONE: Record<string, BadgeTone> = { warning: 'warning', full: 'danger' };
