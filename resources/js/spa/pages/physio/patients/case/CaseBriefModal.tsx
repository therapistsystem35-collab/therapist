import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Drawer } from '@/components/common/Drawer';
import { Meter } from '@/components/common/Meter';
import { Tabs } from '@/components/common/Tabs';
import { useCaseBrief, useStartCaseBrief, type CaseBriefUsage } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { Alert } from '@/components/common/Alert';
import { BriefDiff, BriefHistory, SectionCards } from '../CaseBriefExtras';

/** CaseAgentBriefSheetQuery's button labels (English) by brief status: ready regenerates, failed tries again. */
function generateLabels(status: string | undefined): { idle: string; busy: string } {
  if (status === 'ready') return { idle: t('physio.patients_case_detail_page.regenerate'), busy: t('physio.patients_case_detail_page.regenerating') };
  if (status === 'failed') return { idle: t('physio.patients_case_detail_page.try_again'), busy: t('physio.patients_case_detail_page.trying') };
  return { idle: t('physio.patients_case_detail_page.start'), busy: t('physio.patients_case_detail_page.starting') };
}

/** The server's "out of requests" line; any other failure message is the model's and is shown as sent. */
const OUT_OF_REQUESTS = /^You have used all (\d+) case brief requests\.$/;

/** The AI case brief as a right sheet: usage, the brief itself, what changed since, and earlier briefs. Loads only while open. */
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
  const { locale } = useLocale();
  const labels = generateLabels(brief.data?.status);
  const failed = brief.data?.failed_message ?? '';
  const outOfRequests = OUT_OF_REQUESTS.exec(failed);
  const failedText = outOfRequests ? t('physio.patients_case_detail_page.used_all_brief_requests', { limit: outOfRequests[1] }) : failed;
  // The brief is stored in both languages; Arabic shows the Arabic cards when the model wrote them.
  const sections = locale === 'ar' && brief.data?.has_arabic ? brief.data.sections_ar : (brief.data?.sections_en ?? []);

  return (
    <Drawer
      open={open}
      title={t('physio.patients_case_detail_page.case_brief')}
      subtitle={usage.enabled ? usedOfLimit : t('physio.patients_case_detail_page.not_enabled')}
      side="right"
      size="xl"
      locked={startBrief.isPending}
      onClose={onClose}
      footer={briefTab === 'brief' ? (
        <Button writes variant="primary" type="button" disabled={startBrief.isPending || brief.data?.can_generate === false} onClick={() => startBrief.mutate()} busy={startBrief.isPending} busyLabel={labels.busy}>{labels.idle}</Button>
      ) : undefined}
    >
      <div className="flex flex-col gap-4">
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
              {failedText ? <Alert tone="danger">{failedText}</Alert> : null}
              <SectionCards sections={sections} />
            </>
          ) : null}
          {briefTab === 'diff' ? <BriefDiff patientId={patientId} caseId={caseId} /> : null}
          {briefTab === 'history' ? <BriefHistory patientId={patientId} caseId={caseId} items={brief.data?.history ?? []} /> : null}
        </Tabs>
      </div>
    </Drawer>
  );
}
