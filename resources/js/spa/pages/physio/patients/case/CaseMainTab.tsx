import { useState, type ReactNode } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { FormModal } from '@/components/common/modal/FormModal';
import { RowButton } from '@/components/common/RowButton';
import { Text } from '@/components/common/Text';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import { ArchiveIcon, ArchiveRestoreIcon, DownloadIcon, EllipsisVerticalIcon, Icon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import type { CaseForms } from './caseForms';

type FieldRow = { label: string; value: string };

/** CaseDetailResource prints its referral and activity labels in English; each maps to a key (unknown ones stay). */
const FIELD_KEYS: Record<string, string> = {
  'Referred by Dr.': 'referral_referred_by_dr',
  'Date of referral': 'date_of_referral',
  'Chief Complaint': 'referral_chief_complaint',
  'Past Medical History': 'referral_pmh',
  'Family History': 'referral_family_history',
  'General Health Status': 'referral_general_health',
  Medication: 'referral_medication',
  'Referral Diagnosis': 'referral_diagnosis',
  'Personal Activities': 'activities_personal',
  'Occupational / Work Activities': 'activities_work',
  'Leisure Activities': 'activities_leisure',
  'Assistive / Adaptive Devices': 'activities_devices',
};
const fieldLabel = (label: string): string => (FIELD_KEYS[label] ? t(`physio.patients_case_detail_page.${FIELD_KEYS[label]}`) : label);
/** CaseStatus / CaseSeverity values → their labels; the server's label is the fallback. */
const STATUS_KEYS: Record<string, string> = { active: 'active', on_hold: 'on_hold', closed: 'closed' };
const SEVERITY_KEYS: Record<string, string> = { mild: 'mild', moderate: 'moderate', severe: 'severe' };
type ViewBlock =
  | { title: string; kind: 'text'; text: string }
  | { title: string; kind: 'fields'; fields: FieldRow[] };

export function CaseMainTab({ data, forms, onReopen, reopening, onDelete, onExport, exporting }: {
  data: CaseDetail;
  forms: Pick<CaseForms, 'info' | 'notes' | 'referral' | 'activities' | 'discharge' | 'closeCase' | 'painMap'>;
  onReopen: () => void;
  reopening: boolean;
  onDelete: () => void;
  onExport: () => void;
  exporting: boolean;
}) {
  const { info, notes, referral, activities, discharge, closeCase, painMap } = forms;
  const { locale } = useLocale();
  const referralFields = data.referral
    .filter((field) => field.value)
    .map((field) => ({
      label: fieldLabel(field.label),
      value: field.label === 'Date of referral' ? formatServerDay(field.value, locale, data.referral_form.referred_date) : field.value,
    }));
  const activityFields = data.activities
    .filter((field): field is { label: string; value: string } => Boolean(field.value))
    .map((field) => ({ label: fieldLabel(field.label), value: field.value }));
  const statusText = STATUS_KEYS[data.status] ? t(`physio.patients_case_detail_page.${STATUS_KEYS[data.status]}`) : data.status_label;
  const severityText = data.severity && SEVERITY_KEYS[data.severity] ? t(`physio.patients_case_detail_page.${SEVERITY_KEYS[data.severity]}`) : data.severity_label;
  const injuryDay = data.injury_date_label ? formatServerDay(data.injury_date_label, locale, data.injury_date) : null;
  const endDay = data.end_date_label ? formatServerDay(data.end_date_label, locale, data.end_date) : null;
  const [viewing, setViewing] = useState<ViewBlock | null>(null);

  function openEdit() {
    info.openWith({
      caseEdit_diagnose: data.diagnose ?? '',
      caseEdit_injury_type: data.injury_type ?? '',
      caseEdit_cause: data.cause ?? '',
      caseEdit_status: data.status === 'on_hold' ? 'on_hold' : 'active',
      caseEdit_severity: data.severity ?? '',
      caseEdit_body_area: data.body_area ?? '',
      caseEdit_notes: data.notes,
      caseEdit_discharge_summary: data.discharge_summary,
    });
  }

  const timeline = endDay
    ? `${injuryDay ?? '—'} → ${endDay}`
    : `${injuryDay ?? '—'}${t('physio.patients_case_detail_page.ongoing')}`;

  return (
    <Stack gap="4">
      <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div className="min-w-0 w-full">
          <Card
            title={t('physio.patients_case_detail_page.case_info')}
            headerActions={(
              <DropdownMenu
                align="end"
                label={t('physio.patients_case_detail_page.more_actions')}
                trigger={(
                  <Button variant="ghost" size="sm" iconOnly type="button" aria-label={t('physio.patients_case_detail_page.more_actions')} icon={<Icon icon={EllipsisVerticalIcon} />}>
                    {t('physio.patients_case_detail_page.more_actions')}
                  </Button>
                )}
              >
                {!data.closed ? (
                  <DropdownMenuItem icon={<Icon icon={PencilIcon} />} onSelect={openEdit}>
                    {t('physio.patients_case_detail_page.edit_case')}
                  </DropdownMenuItem>
                ) : null}
                {!data.closed ? (
                  <DropdownMenuItem icon={<Icon icon={ArchiveIcon} />} onSelect={() => closeCase.openWith()}>
                    {t('physio.patients_case_detail_page.close_case')}
                  </DropdownMenuItem>
                ) : (
                  <DropdownMenuItem icon={<Icon icon={ArchiveRestoreIcon} />} disabled={reopening} onSelect={onReopen}>
                    {t('physio.patients_case_detail_page.reopen_case')}
                  </DropdownMenuItem>
                )}
                <DropdownMenuItem icon={<Icon icon={DownloadIcon} />} disabled={exporting} onSelect={onExport}>
                  {t('physio.case_export.export_case')}
                </DropdownMenuItem>
                {!data.closed ? (
                  <DropdownMenuItem tone="danger" icon={<Icon icon={Trash2Icon} />} onSelect={onDelete}>
                    {t('physio.patients_case_detail_page.delete_case')}
                  </DropdownMenuItem>
                ) : null}
              </DropdownMenu>
            )}
          >
            <Stack gap="3">
              <DescriptionList
                columns={4}
                items={[
                  { label: t('physio.patients_case_detail_page.case_type'), value: data.injury_type || '—' },
                  { label: t('physio.patients_case_detail_page.cause'), value: data.cause || '—' },
                  {
                    label: t('physio.patients_case_detail_page.diagnosis'),
                    value: data.diagnose || t('physio.patients_case_detail_page.no_diagnosis_yet'),
                  },
                  { label: t('physio.patients_case_detail_page.status'), value: statusText },
                  { label: t('physio.patients_case_detail_page.severity'), value: severityText || '—' },
                  { label: t('physio.patients_case_detail_page.body_area'), value: data.body_area || '—' },
                  { label: t('physio.patients_case_detail_page.timeline'), value: timeline },
                ]}
              />
              {!data.assessment_completed && !data.diagnose ? (
                <Alert tone="neutral">{t('physio.patients_case_detail_page.assign_and_fill_a_physical_examination')}</Alert>
              ) : null}
            </Stack>
          </Card>
        </div>

        <div className="min-w-0 w-full">
          <Card title={t('physio.patients_case_detail_page.pain_map')}>
            <RowButton
              leading={<PainMapImage variant="thumb" points={data.pain_points} alt={t('physio.patients_case_detail_page.pain_map_thumbnail')} />}
              title={data.pain_points.length === 1 ? t('physio.patients_case_detail_page.one_point') : t('physio.patients_case_detail_page.many_points', { count: data.pain_points.length })}
              onClick={() => painMap.openWith({ points: data.pain_points })}
            />
          </Card>
        </div>
      </div>

      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
        <div className="min-w-0 w-full">
          <BlockCard
            title={t('physio.patients_case_detail_page.notes')}
            empty={t('physio.patients_case_detail_page.no_notes_yet')}
            text={data.notes}
            onView={data.notes ? () => setViewing({ title: t('physio.patients_case_detail_page.notes'), kind: 'text', text: data.notes ?? '' }) : undefined}
            onEdit={data.closed ? undefined : () => notes.openWith({ caseFieldEdit_notes: data.notes ?? '' })}
          />
        </div>
        <div className="min-w-0 w-full">
          <BlockCard
            title={t('physio.patients_case_detail_page.referral')}
            empty={t('physio.patients_case_detail_page.no_referral_details')}
            fields={referralFields}
            onView={referralFields.length > 0 ? () => setViewing({ title: t('physio.patients_case_detail_page.referral'), kind: 'fields', fields: referralFields }) : undefined}
            onEdit={data.closed ? undefined : () => referral.openWith({
              caseReferralEdit_reffered_by: data.referral_form.reffered_by ?? '',
              caseReferralEdit_referred_date: data.referral_form.referred_date ?? '',
              caseReferralEdit_note: data.referral_form.note ?? '',
              caseReferralEdit_pmh: data.referral_form.pmh ?? '',
              caseReferralEdit_family_history: data.referral_form.family_history ?? '',
              caseReferralEdit_general_health_status: data.referral_form.general_health_status ?? '',
              caseReferralEdit_referral_medication: data.referral_form.referral_medication ?? '',
              caseReferralEdit_diagnosis: data.referral_form.diagnosis ?? '',
            })}
          />
        </div>
        <div className="min-w-0 w-full">
          <BlockCard
            title={t('physio.patients_case_detail_page.activities')}
            empty={t('physio.patients_case_detail_page.no_activities_recorded')}
            fields={activityFields}
            onView={activityFields.length > 0 ? () => setViewing({ title: t('physio.patients_case_detail_page.activities'), kind: 'fields', fields: activityFields }) : undefined}
            onEdit={data.closed ? undefined : () => activities.openWith({
              caseActivitiesEdit_activities_personal: data.activities_form.personal ?? '',
              caseActivitiesEdit_activities_work: data.activities_form.work ?? '',
              caseActivitiesEdit_activities_leisure: data.activities_form.leisure ?? '',
              caseActivitiesEdit_activities_devices: data.activities_form.devices ?? '',
            })}
          />
        </div>
        <div className="min-w-0 w-full">
          <BlockCard
            title={t('physio.patients_case_detail_page.discharge_summary')}
            empty={t('physio.patients_case_detail_page.no_discharge_summary')}
            text={data.discharge_summary}
            onView={data.discharge_summary ? () => setViewing({ title: t('physio.patients_case_detail_page.discharge_summary'), kind: 'text', text: data.discharge_summary ?? '' }) : undefined}
            onEdit={data.closed ? undefined : () => discharge.openWith({ caseFieldEdit_discharge_summary: data.discharge_summary ?? '' })}
          />
        </div>
      </div>

      <FormModal
        title={viewing?.title ?? ''}
        dialogId="case-block-view"
        open={viewing !== null}
        onClose={() => setViewing(null)}
        size={viewing?.kind === 'fields' ? 'md' : 'narrow'}
        footer={(
          <Button variant="secondary" type="button" onClick={() => setViewing(null)}>
            {t('kit.close')}
          </Button>
        )}
      >
        {viewing?.kind === 'text' ? <Text preWrap>{viewing.text}</Text> : null}
        {viewing?.kind === 'fields' ? (
          <Stack gap="4">
            {viewing.fields.map((field) => (
              <Stack key={field.label} gap="2">
                <Text tone="muted" size="label">{field.label}</Text>
                <Text preWrap>{field.value}</Text>
              </Stack>
            ))}
          </Stack>
        ) : null}
      </FormModal>
    </Stack>
  );
}

function BlockCard({
  title,
  empty,
  text,
  fields,
  onView,
  onEdit,
}: {
  title: string;
  empty: string;
  text?: string | null;
  fields?: FieldRow[];
  onView?: () => void;
  onEdit?: () => void;
}) {
  const hasFields = (fields?.length ?? 0) > 0;
  const hasText = Boolean(text);
  const actions = onView || onEdit ? (
    <Cluster>
      {onView ? (
        <Button variant="secondary" size="sm" type="button" onClick={onView}>
          {t('physio.patients_case_detail_page.view')}
        </Button>
      ) : null}
      {onEdit ? (
        <Button variant="secondary" size="sm" type="button" onClick={onEdit}>
          {t('physio.patients_case_detail_page.edit')}
        </Button>
      ) : null}
    </Cluster>
  ) : undefined;

  let body: ReactNode;
  if (hasFields && fields) {
    body = <DescriptionList columns={1} items={fields} />;
  } else if (hasText && text) {
    body = <Text clamp title={text}>{text}</Text>;
  } else {
    body = <Text tone="muted">{empty}</Text>;
  }

  return (
    <Card title={title} headerActions={actions}>
      {body}
    </Card>
  );
}
