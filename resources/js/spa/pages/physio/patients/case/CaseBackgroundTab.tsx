import type { ReactNode } from 'react';
import { Card } from '@/components/common/Card';
import {
  CaseActivityTile,
  CaseCardTitle,
  CaseEditButton,
  CaseEmptyLine,
  CaseFactTile,
  CaseHighlightField,
  CaseMissingLine,
  CaseReadField,
  CaseReadList,
  CaseTabGrid,
  CaseTileGrid,
} from '@/components/common/casepage/CaseRead';
import { AccessibilityIcon, ActivityIcon, BikeIcon, BriefcaseIcon, StethoscopeIcon, UserRoundIcon, type IconComponent } from '@/components/common/icons';
import { ClampedText } from '@/components/common/session/SessionText';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { emptyCount, fieldLabel } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

type Field = { label: string; value: string };

/** The server's English labels (CaseDetailResource) that get their own treatment; everything else is a narrative field. */
const REFERRED_BY = 'Referred by Dr.';
const REFERRAL_DATE = 'Date of referral';
const REFERRAL_DIAGNOSIS = 'Referral Diagnosis';
const ACTIVITY_ICONS: Record<string, IconComponent> = {
  'Personal Activities': UserRoundIcon,
  'Occupational / Work Activities': BriefcaseIcon,
  'Leisure Activities': BikeIcon,
  'Assistive / Adaptive Devices': AccessibilityIcon,
};

/*
 * A value that would run past two lines in one of the two field columns (about 35 characters a line at the narrowest
 * column, 1280px with both cards side by side), or that has its own line breaks, spans both columns.
 */
const WIDE_VALUE = 70;
const isWide = (value: string): boolean => value.length > WIDE_VALUE || value.includes('\n');

/** One background section: its filled fields, then "N fields empty" (or the section's empty text) with an Add link. */
function BackgroundCard({
  title,
  icon,
  empty,
  emptyText,
  hasFields,
  closed,
  editLabel,
  addLabel,
  onEdit,
  children,
}: {
  title: string;
  icon: IconComponent;
  /** How many fields of the section's form are blank. */
  empty: number;
  emptyText: string;
  hasFields: boolean;
  closed: boolean;
  editLabel: string;
  addLabel: string;
  onEdit: () => void;
  children: ReactNode;
}) {
  const add = closed ? {} : { action: text('add'), actionLabel: addLabel, onAction: onEdit };

  return (
    <Card
      header={<CaseCardTitle icon={icon}>{title}</CaseCardTitle>}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={editLabel} onClick={onEdit}>{text('edit')}</CaseEditButton>}
    >
      {hasFields ? (
        <div className="flex flex-col gap-4">
          {children}
          {empty > 0 ? (
            <CaseMissingLine {...add}>{empty === 1 ? text('fields_empty_one') : text('fields_empty_many', { count: empty })}</CaseMissingLine>
          ) : null}
        </div>
      ) : (
        <CaseEmptyLine {...add}>{emptyText}</CaseEmptyLine>
      )}
    </Card>
  );
}

/**
 * Background: Reason for referral and Activities, side by side from 1280px and stacked below. Every field the server
 * sends with a value is shown (Referred date, Work and Leisure included), in two columns from 768px; the blank ones
 * collapse into one "N fields empty" line. Each section has one Edit.
 */
export function CaseBackgroundTab({ data, onEditReferral, onEditActivities }: { data: CaseDetail; onEditReferral: () => void; onEditActivities: () => void }) {
  const { locale } = useLocale();
  const filled = data.referral.filter((field) => field.value);
  const referredBy = filled.find((field) => field.label === REFERRED_BY);
  const referralDate = filled.find((field) => field.label === REFERRAL_DATE);
  const diagnosis = filled.find((field) => field.label === REFERRAL_DIAGNOSIS);
  const narrative: Field[] = filled
    .filter((field) => field !== referredBy && field !== referralDate && field !== diagnosis)
    .map((field) => ({ label: fieldLabel(field.label), value: field.value }));
  const activities = data.activities.filter((field): field is Field => Boolean(field.value));

  return (
    <CaseTabGrid
      from="xl"
      split="halves"
      main={(
        <BackgroundCard
          title={text('reason_for_referral')}
          icon={StethoscopeIcon}
          hasFields={filled.length > 0}
          empty={emptyCount(data.referral_form)}
          emptyText={text('no_referral_details')}
          closed={data.closed}
          editLabel={text('edit_referral')}
          addLabel={text('add_referral_details')}
          onEdit={onEditReferral}
        >
          {referredBy || referralDate ? (
            <CaseTileGrid>
              {referredBy ? <CaseFactTile label={fieldLabel(referredBy.label)}>{referredBy.value}</CaseFactTile> : null}
              {referralDate ? (
                <CaseFactTile label={fieldLabel(referralDate.label)}>{formatServerDay(referralDate.value, locale, data.referral_form.referred_date)}</CaseFactTile>
              ) : null}
            </CaseTileGrid>
          ) : null}
          {diagnosis ? (
            <CaseHighlightField label={fieldLabel(diagnosis.label)}>
              <ClampedText expandable>{diagnosis.value}</ClampedText>
            </CaseHighlightField>
          ) : null}
          {narrative.length > 0 ? (
            <CaseReadList columns={2}>
              {narrative.map((field) => (
                <CaseReadField key={field.label} label={field.label} wide={isWide(field.value)}>
                  <ClampedText expandable>{field.value}</ClampedText>
                </CaseReadField>
              ))}
            </CaseReadList>
          ) : null}
        </BackgroundCard>
      )}
      side={(
        <BackgroundCard
          title={text('activities')}
          icon={ActivityIcon}
          hasFields={activities.length > 0}
          empty={emptyCount(data.activities_form)}
          emptyText={text('no_activities_details')}
          closed={data.closed}
          editLabel={text('edit_activities')}
          addLabel={text('add_activities_details')}
          onEdit={onEditActivities}
        >
          <CaseTileGrid>
            {activities.map((field) => (
              <CaseActivityTile key={field.label} icon={ACTIVITY_ICONS[field.label] ?? ActivityIcon} label={fieldLabel(field.label)} wide={isWide(field.value)}>
                <ClampedText expandable>{field.value}</ClampedText>
              </CaseActivityTile>
            ))}
          </CaseTileGrid>
        </BackgroundCard>
      )}
    />
  );
}
