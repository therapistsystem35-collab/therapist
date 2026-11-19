import { Badge } from '@/components/common/Badge';
import { CollapsibleCard } from '@/components/common/CollapsibleCard';
import { IconCircleButton } from '@/components/common/IconCircleButton';
import {
  CaseAssessList,
  CaseAssessRow,
  CaseBlock,
  CaseBlockGrid,
  CaseBlockLink,
  CaseBlockText,
  CaseField,
  CaseFieldList,
  type CaseAssessAction,
} from '@/components/common/casepage/CaseInfo';
import { EyeIcon, PencilIcon } from '@/components/common/icons';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseAssessment, CaseDetail } from '../../../../lib/api/physio/cases';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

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
const fieldLabel = (label: string): string => (FIELD_KEYS[label] ? text(FIELD_KEYS[label]) : label);

type Field = { label: string; value: string };

/** Production's "view full" text: the first two referral facts on a line each, then every other field as "Label:" over its text. */
export function previewText(fields: Field[], inline: number): string {
  const lines = fields.slice(0, inline).map((field) => `${field.label}: ${field.value}`);
  const blocks = fields.slice(inline).map((field) => `${field.label}:\n${field.value}`);

  return [lines.join('\n'), blocks.join('\n\n')].filter((part) => part !== '').join('\n\n');
}

/** Referral & Assessment (Filament's collapsible referral card): Reason for Referral, Activities and the assigned templates. */
export function CaseReferralSection({
  data,
  forceOpen,
  onEditReferral,
  onEditActivities,
  onPreview,
  onAssign,
  onFill,
  onView,
  onDelete,
}: {
  data: CaseDetail;
  forceOpen: boolean;
  onEditReferral: () => void;
  onEditActivities: () => void;
  onPreview: (title: string, body: string) => void;
  onAssign: () => void;
  onFill: (entry: CaseAssessment) => void;
  onView: (entry: CaseAssessment) => void;
  onDelete: (entry: CaseAssessment) => void;
}) {
  const { locale } = useLocale();
  const referral: Field[] = data.referral
    .filter((field) => field.value)
    .map((field) => ({
      label: fieldLabel(field.label),
      value: field.label === 'Date of referral' ? formatServerDay(field.value, locale, data.referral_form.referred_date) : field.value,
    }));
  const activities: Field[] = data.activities
    .filter((field): field is { label: string; value: string } => Boolean(field.value))
    .map((field) => ({ label: fieldLabel(field.label), value: field.value }));

  const rowActions = (entry: CaseAssessment): CaseAssessAction[] => {
    if (!entry.filled) {
      return data.closed ? [] : [{ key: 'fill', label: text('fill'), onSelect: () => onFill(entry) }];
    }

    return [
      { key: 'view', label: text('view'), onSelect: () => onView(entry) },
      ...(data.closed ? [] : [{ key: 'delete', label: text('delete'), tone: 'danger' as const, onSelect: () => onDelete(entry) }]),
    ];
  };

  return (
    <CollapsibleCard
      id="case-referral-assessment"
      title={text('referral_and_assessment')}
      collapsedSubtitle={text('tap_to_expand')}
      persistKey="theralink.physio.caseDetail.referralOpen"
      forceOpen={forceOpen}
    >
      <CaseBlockGrid layout="referral">
        <CaseBlock
          label={text('reason_for_referral')}
          accent="referral"
          actions={(
            <>
              {data.closed ? null : <IconCircleButton label={text('edit_referral')} icon={PencilIcon} onClick={onEditReferral} />}
              <IconCircleButton
                label={text('view_referral')}
                icon={EyeIcon}
                onClick={() => onPreview(text('reason_for_referral'), referral.length > 0 ? previewText(referral, 2) : text('no_referral_details'))}
              />
            </>
          )}
        >
          {referral.length > 0 ? (
            <CaseFieldList>
              {referral.map((field) => <CaseField key={field.label} label={field.label} accent="referral">{field.value}</CaseField>)}
            </CaseFieldList>
          ) : (
            <CaseBlockText tone="empty">{text('no_referral_details')}</CaseBlockText>
          )}
        </CaseBlock>

        <CaseBlock
          label={text('activities')}
          accent="activities"
          actions={(
            <>
              {data.closed ? null : <IconCircleButton label={text('edit_activities')} icon={PencilIcon} onClick={onEditActivities} />}
              <IconCircleButton
                label={text('view_activities')}
                icon={EyeIcon}
                onClick={() => onPreview(text('activities'), activities.length > 0 ? previewText(activities, 0) : text('no_activities_details'))}
              />
            </>
          )}
        >
          {activities.length > 0 ? (
            <CaseFieldList>
              {activities.map((field) => <CaseField key={field.label} label={field.label} accent="activities">{field.value}</CaseField>)}
            </CaseFieldList>
          ) : (
            <CaseBlockText tone="empty">{text('no_activities_details')}</CaseBlockText>
          )}
        </CaseBlock>

        <CaseBlock
          label={text('assessment_templates')}
          accent="assessment"
          actions={data.closed ? undefined : <CaseBlockLink onClick={onAssign}>{text('assign_template')}</CaseBlockLink>}
        >
          {data.assessments.length === 0 ? (
            <CaseBlockText tone="empty">{text('no_templates_assigned_yet')}</CaseBlockText>
          ) : (
            <CaseAssessList>
              {data.assessments.map((entry) => (
                <CaseAssessRow
                  key={entry.id}
                  name={entry.name}
                  badge={<Badge tone={entry.filled ? 'success' : 'warning'}>{entry.filled ? text('filled') : text('not_yet_filled')}</Badge>}
                  meta={entry.filled ? text('last_filled', { date: formatServerDay(entry.filled_at_label, locale) }) : text('not_yet_filled')}
                  actions={rowActions(entry)}
                />
              ))}
            </CaseAssessList>
          )}
        </CaseBlock>
      </CaseBlockGrid>
    </CollapsibleCard>
  );
}
