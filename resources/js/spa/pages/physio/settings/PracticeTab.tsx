import { useState, type FormEvent } from 'react';
import { Alert } from '@/components/common/Alert';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Field as KitField } from '@/components/common/Field';
import { InfoTip } from '@/components/common/InfoTip';
import { Label } from '@/components/common/Label';
import { Meter, type MeterTone } from '@/components/common/Meter';
import { SettingsCard } from '@/components/common/SettingsCard';
import { Text } from '@/components/common/Text';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { AffixInput } from '@/components/common/practice/AffixInput';
import { InlineSaveRow } from '@/components/common/practice/InlineSaveRow';
import { TimezoneCombobox } from '@/components/common/practice/TimezoneCombobox';
import { useSaveCurrency, useSaveTimezone, type SettingsPayload } from '../../../lib/api/physio/settings';
import { t } from '@/lib/i18n/t';

const text = (key: string) => t(`physio.settings_practice_tab.${key}`);

/** "89500" becomes "89,500" as the user types; anything but digits is dropped. */
const withSeparators = (value: string) => value.replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');

/** A label with the info tip right after it. */
function TipLabel({ htmlFor, label, tip }: { htmlFor: string; label: string; tip: string }) {
  return (
    <div className="flex items-center gap-1">
      <Label htmlFor={htmlFor} required>{label}</Label>
      <InfoTip label={label}>{tip}</InfoTip>
    </div>
  );
}

export function PracticeForm({ payload }: { payload: SettingsPayload }) {
  const [rate, setRate] = useState(payload.lbp_rate);
  const [timezone, setTimezone] = useState(payload.timezone);
  const [confirming, setConfirming] = useState<'rate' | 'zone' | null>(null);
  const saveRate = useSaveCurrency();
  const saveZone = useSaveTimezone();
  const saving = confirming === 'rate' ? saveRate.isPending : saveZone.isPending;

  const storage = payload.storage;

  function ask(which: 'rate' | 'zone') {
    return (event: FormEvent<HTMLFormElement>) => {
      event.preventDefault();
      if (event.currentTarget.reportValidity()) setConfirming(which);
    };
  }

  function apply() {
    const done = { onSuccess: () => setConfirming(null), onError: () => setConfirming(null) };
    if (confirming === 'rate') saveRate.mutate(rate, done);
    else saveZone.mutate(timezone, done);
  }

  return (
    <>
      <SettingsCard title={text('currency')} description={text('used_to_convert_usd_amounts_to_lebanese')}>
        <form className="flex flex-col gap-2" onSubmit={ask('rate')}>
          <TipLabel htmlFor="settings-lbp-rate" label={text('lbp_rate')} tip={text('lbp_rate_tip')} />
          <InlineSaveRow
            control={(
              <KitField id="settings-lbp-rate" error={saveRate.fieldErrors.lbp_rate || null}>
                <AffixInput required inputMode="numeric" autoComplete="off" prefix={text('n1_usd')} suffix={text('l_l')} placeholder={text('e_g_89_500')} value={rate} onChange={(event) => setRate(withSeparators(event.target.value))} />
              </KitField>
            )}
            action={<Button variant="primary" type="submit" disabled={saveRate.isPending} busy={saveRate.isPending} busyLabel={text('saving')}>{text('save_rate')}</Button>}
          />
        </form>
      </SettingsCard>

      <SettingsCard title={text('time_zone')} description={text('sets_when_reminders_are_sent')}>
        <form className="flex flex-col gap-2" onSubmit={ask('zone')}>
          <TipLabel htmlFor="settings-timezone" label={text('practice_time_zone')} tip={text('time_zone_tip')} />
          <InlineSaveRow
            control={(
              <KitField id="settings-timezone" error={saveZone.fieldErrors.timezone || null}>
                <TimezoneCombobox zones={payload.timezones} value={timezone} onChange={setTimezone} placeholder={text('select_time_zone')} searchPlaceholder={text('search_time_zone')} />
              </KitField>
            )}
            action={<Button variant="primary" type="submit" disabled={saveZone.isPending} busy={saveZone.isPending} busyLabel={text('saving')}>{text('save_time_zone')}</Button>}
          />
          <Text size="label" tone="muted">{text('appointments_and_reminders_are_scheduled_in')}</Text>
        </form>
      </SettingsCard>

      {storage && (
        <SettingsCard title={text('storage')} description={text('patient_files_and_documents_uploaded_to_your')}>
          <Stack gap="3">
            <Cluster>
              <Text weight="medium">{storage.used_label}</Text>
              <Text tone="muted">{storage.used_percent}%</Text>
              <Badge tone={STORAGE_TONE[storage.status] ?? 'success'}>{storage.status.toUpperCase()}</Badge>
            </Cluster>
            <Meter value={storage.used_percent} tone={STORAGE_METER[storage.status]} label={text('storage_used')} valueText={`${storage.used_label} (${storage.used_percent}%)`} />
            <DescriptionList
              columns={3}
              items={[
                { label: text('used'), value: storage.used_compact },
                { label: text('files'), value: storage.file_count.toLocaleString() },
                { label: text('remaining'), value: storage.remaining_label },
              ]}
            />
            {storage.status === 'warning' && <Alert tone="warning">{text('you_are_approaching_your_storage_limit')}</Alert>}
            {storage.status === 'full' && <Alert tone="danger">{text('your_storage_is_full_new_file_uploads_are')}</Alert>}
          </Stack>
        </SettingsCard>
      )}

      <SettingsSaveConfirmModal
        open={confirming !== null}
        submitting={saving}
        pendingSectionLabel={text(confirming === 'rate' ? 'currency' : 'practice_time_zone')}
        onCancel={() => { if (!saving) setConfirming(null); }}
        onConfirm={apply}
      />
    </>
  );
}

const STORAGE_TONE: Record<string, BadgeTone> = { warning: 'warning', full: 'danger' };
const STORAGE_METER: Record<string, MeterTone> = { warning: 'warning', full: 'danger' };
