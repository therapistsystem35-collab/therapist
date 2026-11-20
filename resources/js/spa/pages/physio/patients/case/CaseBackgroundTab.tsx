import type { ReactNode } from 'react';
import { Card } from '@/components/common/Card';
import { CaseField, CaseFieldGroup, CaseFieldGroups, CaseFieldItems, CaseFieldList, CaseFactsLine, type CaseFact } from '@/components/common/casepage/CaseFieldList';
import { CaseLongText } from '@/components/common/casepage/CaseLongText';
import { isFilled, splitMedication } from '@/components/common/casepage/caseText';
import { CaseCardTitle, CaseEditButton, CaseEmptyLine, CaseMissingLine, CaseTabGrid } from '@/components/common/casepage/CaseRead';
import { ActivityIcon, FileTextIcon, type IconComponent } from '@/components/common/icons';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { CaseDetail } from '../../../../lib/api/physio/cases';
import { ACTIVITY_ROW_ORDER, emptyCount, fieldKey, fieldLabel, orderByKey, referralSections } from './caseFormat';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);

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
      spacing="relaxed"
      header={<CaseCardTitle icon={icon}>{title}</CaseCardTitle>}
      divided={false}
      headerActions={closed ? undefined : <CaseEditButton label={editLabel} onClick={onEdit}>{text('edit')}</CaseEditButton>}
    >
      {hasFields ? (
        <div className="flex flex-col gap-5">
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
 * Background: Reason for referral (two thirds) and Activities (one third) side by side from 1280px, stacked below. Every field the server
 * sends with a value is shown: the referring doctor and date as one facts line, then the referring doctor's diagnosis as the lead, then the labelled rows in two groups (Referral, Medical history); the blank ones collapse into one "N fields empty" line. Each section has one Edit.
 */
export function CaseBackgroundTab({ data, onEditReferral, onEditActivities }: { data: CaseDetail; onEditReferral: () => void; onEditActivities: () => void }) {
  const { locale } = useLocale();
  const filled = data.referral.filter((field) => isFilled(field.value));
  const { referredBy, date, lead, referral, history } = referralSections(filled);
  const facts: CaseFact[] = [];
  if (referredBy) {
    facts.push({ label: fieldLabel(referredBy.label), value: referredBy.value });
  }
  if (date) {
    facts.push({ label: fieldLabel(date.label), value: formatServerDay(date.value, locale, data.referral_form.referred_date) });
  }
  const row = (field: (typeof filled)[number]) => {
    const items = fieldKey(field.label) === 'referral_medication' ? splitMedication(field.value) : [];

    return (
      <CaseField key={field.label} label={fieldLabel(field.label)}>
        {items.length > 1 ? <CaseFieldItems items={items} /> : <CaseLongText text={field.value} />}
      </CaseField>
    );
  };
  const activities = orderByKey(data.activities.filter((field) => isFilled(field.value)), ACTIVITY_ROW_ORDER);

  return (
    <CaseTabGrid
      from="xl"
      split="two-thirds"
      main={(
        <BackgroundCard
          title={text('reason_for_referral')}
          icon={FileTextIcon}
          hasFields={filled.length > 0}
          empty={emptyCount(data.referral_form)}
          emptyText={text('no_referral_details')}
          closed={data.closed}
          editLabel={text('edit_referral')}
          addLabel={text('add_referral_details')}
          onEdit={onEditReferral}
        >
          {facts.length > 0 ? <CaseFactsLine items={facts} /> : null}
          {lead ? (
            <CaseFieldList>
              <CaseField label={fieldLabel(lead.label)}>
                <CaseLongText text={lead.value} lead />
              </CaseField>
            </CaseFieldList>
          ) : null}
          <CaseFieldGroups>
            {referral.length > 0 ? (
              <CaseFieldGroup title={text('referral_group_referral')}>
                <CaseFieldList>{referral.map(row)}</CaseFieldList>
              </CaseFieldGroup>
            ) : null}
            {history.length > 0 ? (
              <CaseFieldGroup title={text('referral_group_medical_history')}>
                <CaseFieldList>{history.map(row)}</CaseFieldList>
              </CaseFieldGroup>
            ) : null}
          </CaseFieldGroups>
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
          <CaseFieldList density="compact">
            {activities.map((field) => (
              <CaseField key={field.label} label={fieldLabel(field.label)}>
                <CaseLongText text={field.value ?? ''} />
              </CaseField>
            ))}
          </CaseFieldList>
        </BackgroundCard>
      )}
    />
  );
}
