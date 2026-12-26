import { SettingsLeavePrompt } from './SettingsLeavePrompt';
import { toAsciiDigits } from '@/lib/booking/digits';
import { useState, type FormEvent } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Field as KitField } from '@/components/common/Field';
import { InfoTip } from '@/components/common/InfoTip';
import { Label } from '@/components/common/Label';
import { Meter, type MeterTone } from '@/components/common/Meter';
import { SettingsCard } from '@/components/common/SettingsCard';
import { SettingsSaveConfirmModal } from '@/components/common/modal/SettingsSaveConfirmModal';
import { AffixInput } from '@/components/common/practice/AffixInput';
import { InlineSaveRow } from '@/components/common/practice/InlineSaveRow';
import { TimezoneCombobox } from '@/components/common/practice/TimezoneCombobox';
import { useSaveCurrency, useSaveTimezone, type SettingsPayload } from '../../../lib/api/physio/settings';
import { formatPercent } from '@/lib/dates/format';
import { formatNumber } from '@/lib/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';

const text = (key: string) => t(`physio.settings_practice_tab.${key}`);

/** The storage status codes the API sends, as lang keys. */
const STORAGE_STATUS_KEYS: Record<string, string> = { normal: 'storage_status_normal', warning: 'storage_status_warning', full: 'storage_status_full' };

/** "89500" becomes "89,500" as the user types; anything but digits is dropped. */
const withSeparators = (value: string) => toAsciiDigits(value).replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');

/** A label with the info tip right after it. */
function TipLabel({ htmlFor, label, tip }: { htmlFor: string; label: string; tip: string }) {
  return (
    <div className="flex items-center gap-1">
      <Label htmlFor={htmlFor} required>{label}</Label>
      <InfoTip label={label} appearance="card">{tip}</InfoTip>
    </div>
  );
}

export function PracticeForm({ payload }: { payload: SettingsPayload }) {
  const { locale } = useLocale();
  const [rate, setRate] = useState(payload.lbp_rate);
  const [timezone, setTimezone] = useState(payload.timezone);
  const [savedRate, setSavedRate] = useState(rate);
  const [savedZone, setSavedZone] = useState(timezone);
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
    const onSettled = () => setConfirming(null);
    if (confirming === 'rate') saveRate.mutate(rate, { onSuccess: () => setSavedRate(rate), onSettled });
    else saveZone.mutate(timezone, { onSuccess: () => setSavedZone(timezone), onSettled });
  }

  return (
    <>
      <SettingsCard kind="sheet" title={text('currency')} description={text('used_to_convert_usd_amounts_to_lebanese')}>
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

      <SettingsCard kind="sheet" title={text('time_zone')} description={text('time_zone_description')}>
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
        </form>
      </SettingsCard>

      {storage && (
        <SettingsCard kind="sheet" title={text('storage')} description={text('patient_files_and_documents_uploaded_to_your')}>
          <div className="flex flex-col gap-[0.65rem]">
            <div className="flex items-center gap-4 max-[640px]:flex-col max-[640px]:items-start max-[640px]:gap-2">
              <div className="w-full min-w-0 flex-1">
                <div className="mb-1 flex flex-wrap items-center justify-between gap-x-3">
                  <bdi className="text-small font-medium text-foreground">{storage.used_label}</bdi>
                  <span className="text-small font-bold text-foreground">{formatPercent(storage.used_percent, locale)}</span>
                </div>
                <div className="mt-2 rtl:-scale-x-100">
                  <Meter value={storage.used_percent} tone={STORAGE_METER[storage.status]} label={text('storage_used')} valueText={`${storage.used_label} (${formatPercent(storage.used_percent, locale)})`} />
                </div>
              </div>
              <div className="shrink-0">
                <span className={`inline-block rounded-full px-2.5 py-0.5 text-[11px] leading-normal font-semibold tracking-[0.04em] uppercase ${STORAGE_PILL[storage.status] ?? STORAGE_PILL.normal}`}>{STORAGE_STATUS_KEYS[storage.status] ? text(STORAGE_STATUS_KEYS[storage.status]) : storage.status}</span>
              </div>
            </div>
            <dl className="m-0 mt-[0.65rem] grid grid-cols-3 gap-2 border-t border-border pt-[0.55rem] max-[640px]:grid-cols-1 max-[640px]:gap-[0.85rem]">
              {[
                { label: text('used'), value: storage.used_compact },
                { label: text('files'), value: formatNumber(storage.file_count) },
                { label: text('remaining'), value: storage.remaining_label },
              ].map((item) => (
                <div key={item.label} className="min-w-0 rounded-lg border border-border bg-muted/50 px-2 py-[0.4rem]">
                  <dt className="mb-1 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase">{item.label}</dt>
                  <dd className="m-0 text-sm font-semibold text-foreground"><bdi>{item.value}</bdi></dd>
                </div>
              ))}
            </dl>
            {storage.status === 'warning' && <Alert tone="warning">{text('you_are_approaching_your_storage_limit')}</Alert>}
            {storage.status === 'full' && <Alert tone="danger">{text('your_storage_is_full_new_file_uploads_are')}</Alert>}
          </div>
        </SettingsCard>
      )}

      <SettingsLeavePrompt dirty={rate !== savedRate || timezone !== savedZone} />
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

/** Production's storage pill (its storage badge): a pale fill and a darker text per status. */
const STORAGE_PILL: Record<string, string> = {
  normal: 'bg-[#eaf3de] text-[#3b6d11] dark:bg-success-pill dark:text-success-pill-foreground',
  warning: 'bg-[#fffbeb] text-warning-soft-foreground dark:bg-warning/15 dark:text-warning-soft-foreground',
  full: 'bg-[#fef2f2] text-[#b91c1c] dark:bg-destructive/15 dark:text-destructive',
};
const STORAGE_METER: Record<string, MeterTone> = { warning: 'warning', full: 'danger' };
