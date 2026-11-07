import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Meter } from '@/components/common/Meter';
import { Tabs } from '@/components/common/Tabs';
import { FormModal } from '@/components/common/modal/FormModal';
import { useCaseBrief, useStartCaseBrief, type CaseBriefUsage } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import { Alert } from '@/components/common/Alert';
import { BriefDiff, BriefHistory, SectionCards } from '../CaseBriefExtras';

/** The AI case brief: usage, the brief itself, what changed since, and earlier briefs. Loads only while open. */
export function CaseBriefModal({ patientId, caseId, usage, open, onClose }: {
  patientId: string;
  caseId: string;
  usage: CaseBriefUsage;
  open: boolean;
  onClose: () => void;
}) {
  const [briefTab, setBriefTab] = useState<'brief' | 'diff' | 'history'>('brief');
  const brief = useCaseBrief(patientId, caseId, open);
  const startBrief = useStartCaseBrief(patientId, caseId);
  const usedOfLimit = t('physio.patients_case_detail_page.used_of_limit', { used: usage.used, limit: usage.limit });

  return (
    <FormModal title={t('physio.patients_case_detail_page.case_brief')} subtitle={usage.enabled ? usedOfLimit : t('physio.patients_case_detail_page.not_enabled')} open={open} dialogId="case-brief" size="wide" locked={startBrief.isPending} onClose={onClose}>
      <Meter value={usage.percent} label={t('physio.patients_case_detail_page.case_brief_usage')} valueText={usedOfLimit} />
      <Tabs
        label={t('physio.patients_case_detail_page.case_brief')}
        value={briefTab}
        onChange={(id) => setBriefTab(id as 'brief' | 'diff' | 'history')}
        tabs={[
          { id: 'brief', label: t('physio.case_brief_history.tab_brief') },
          { id: 'diff', label: t('physio.case_brief_history.tab_diff') },
          { id: 'history', label: t('physio.case_brief_history.tab_history'), hint: brief.data?.history.length ? String(brief.data.history.length) : undefined },
        ]}
      >
        {briefTab === 'brief' ? (
          <>
            {brief.data?.failed_message ? <Alert tone="danger">{brief.data.failed_message}</Alert> : null}
            <SectionCards sections={brief.data?.sections_en ?? []} />
            <Button variant="primary" type="button" disabled={startBrief.isPending || brief.data?.can_generate === false} onClick={() => startBrief.mutate()} busy={startBrief.isPending} busyLabel={brief.data?.generate_busy_label ?? t('physio.patients_case_detail_page.starting')}>{brief.data?.generate_label ?? t('physio.patients_case_detail_page.start')}</Button>
          </>
        ) : null}
        {briefTab === 'diff' ? <BriefDiff patientId={patientId} caseId={caseId} /> : null}
        {briefTab === 'history' ? <BriefHistory patientId={patientId} caseId={caseId} items={brief.data?.history ?? []} /> : null}
      </Tabs>
    </FormModal>
  );
}
