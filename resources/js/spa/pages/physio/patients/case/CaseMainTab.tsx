import { Alert } from '@/components/common/Alert';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { RowButton } from '@/components/common/RowButton';
import { Text } from '@/components/common/Text';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import { ArchiveIcon, ArchiveRestoreIcon, DownloadIcon, EllipsisVerticalIcon, Icon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import type { CaseForms } from './caseForms';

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
  const filledActivities = data.activities.filter((field) => field.value);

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

  return (
    <div className="grid gap-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
      <Stack gap="4">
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
            columns={2}
            items={[
              { label: t('physio.patients_case_detail_page.case_type'), value: data.injury_type || '—' },
              { label: t('physio.patients_case_detail_page.cause'), value: data.cause || '—' },
              {
                label: t('physio.patients_case_detail_page.diagnosis'),
                value: data.diagnose || t('physio.patients_case_detail_page.no_diagnosis_yet'),
              },
              { label: t('physio.patients_case_detail_page.status'), value: data.status_label },
              { label: t('physio.patients_case_detail_page.severity'), value: data.severity_label || '—' },
              { label: t('physio.patients_case_detail_page.body_area'), value: data.body_area || '—' },
              {
                label: t('physio.patients_case_detail_page.timeline'),
                value: (
                  <Text as="span">
                    {data.injury_date_label ?? '—'}
                    {data.end_date_label ? <> → {data.end_date_label}</> : <>{t('physio.patients_case_detail_page.ongoing')}</>}
                  </Text>
                ),
              },
            ]}
          />
          {!data.assessment_completed && !data.diagnose ? (
            <Alert tone="neutral">{t('physio.patients_case_detail_page.assign_and_fill_a_physical_examination')}</Alert>
          ) : null}
          </Stack>
        </Card>

        <Card title={t('physio.patients_case_detail_page.pain_map')}>
          <RowButton
            leading={<PainMapImage variant="thumb" points={data.pain_points} alt={t('physio.patients_case_detail_page.pain_map_thumbnail')} />}
            title={data.pain_points.length === 1 ? t('physio.patients_case_detail_page.one_point') : t('physio.patients_case_detail_page.many_points', { count: data.pain_points.length })}
            onClick={() => painMap.openWith({ points: data.pain_points })}
          />
        </Card>
      </Stack>

      <Stack gap="4">
        <BlockCard
          title={t('physio.patients_case_detail_page.notes')}
          text={data.notes}
          empty={t('physio.patients_case_detail_page.no_notes_yet')}
          onEdit={data.closed ? undefined : () => notes.openWith({ caseFieldEdit_notes: data.notes ?? '' })}
        />
        <BlockCard
          title={t('physio.patients_case_detail_page.referral')}
          text={data.referral.map((field) => `${field.label}: ${field.value}`).join('\n') || null}
          empty={t('physio.patients_case_detail_page.no_referral_details')}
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
        <BlockCard
          title={t('physio.patients_case_detail_page.activities')}
          text={filledActivities.map((field) => `${field.label}:\n${field.value}`).join('\n\n') || null}
          empty={t('physio.patients_case_detail_page.no_activities_recorded')}
          onEdit={data.closed ? undefined : () => activities.openWith({
            caseActivitiesEdit_activities_personal: data.activities_form.personal ?? '',
            caseActivitiesEdit_activities_work: data.activities_form.work ?? '',
            caseActivitiesEdit_activities_leisure: data.activities_form.leisure ?? '',
            caseActivitiesEdit_activities_devices: data.activities_form.devices ?? '',
          })}
        />
        <BlockCard
          title={t('physio.patients_case_detail_page.discharge_summary')}
          text={data.discharge_summary}
          empty={t('physio.patients_case_detail_page.no_discharge_summary')}
          onEdit={data.closed ? undefined : () => discharge.openWith({ caseFieldEdit_discharge_summary: data.discharge_summary ?? '' })}
        />
      </Stack>
    </div>
  );
}

function BlockCard({ title, text, empty, onEdit }: { title: string; text: string | null; empty: string; onEdit?: () => void }) {
  return (
    <Card
      title={title}
      actions={onEdit ? <Button variant="secondary" size="sm" type="button" onClick={onEdit}>{t('physio.patients_case_detail_page.edit')}</Button> : undefined}
    >
      {text ? <Text preWrap>{text}</Text> : <Text tone="muted">{empty}</Text>}
    </Card>
  );
}
