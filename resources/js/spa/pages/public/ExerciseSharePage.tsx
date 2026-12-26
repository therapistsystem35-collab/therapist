import { useEffect, useState, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import axios from 'axios';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { MediaCard } from '@/components/common/MediaCard';
import { spaConfig } from '../../lib/spaConfig';
import { PublicShell } from '../../shells/PublicLayout';
import { NotFoundPage } from '../shared/RouteErrorPage';
import { t } from '@/lib/i18n/t';

type Payload = {
  found?: boolean;
  name?: string;
  steps?: string[];
  has_media?: boolean;
};

export function ExerciseSharePage(): ReactNode {
  const { token = '' } = useParams();
  const [payload, setPayload] = useState<Payload | null>(null);
  const appName = spaConfig().appName ?? 'TheraLink';

  useEffect(() => {
    let cancelled = false;

    void axios
      .get<Payload>(`/e/${token}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        validateStatus: (status) => status < 500,
      })
      .then((response) => {
        if (!cancelled) {
          setPayload(response.data ?? { found: false });
        }
      });

    return () => {
      cancelled = true;
    };
  }, [token]);

  useEffect(() => {
    if (payload?.found && payload.name) {
      document.title = `${payload.name} · ${appName}`;
    }
  }, [payload, appName]);

  if (payload === null) {
    return null;
  }

  // Revoked after this page loaded; an unknown token never gets here (ExerciseShareController answers 404).
  if (payload.found !== true) {
    return <NotFoundPage fullPage />;
  }

  const steps = payload.steps ?? [];
  const hasMedia = payload.has_media === true;

  return (
    <PublicShell>
      <header className="flex w-full">
        <span className="flex items-center">
          <img src="/Images/Logo-dashboards.webp" alt={appName} decoding="async" />
        </span>
      </header>
      {hasMedia ? (
        <MediaCard
          image={`/e/${token}/media`}
          title={payload.name ?? ''}
          meta={
            <Button variant="primary" type="button" onClick={() => { window.location.assign(`/e/${token}/download`); }}>{t('portal.pages_public_exercise_share_page.save_to_phone')}</Button>
          }
        />
      ) : (
        <Card title={payload.name}>
          {steps.length > 0 ? (
            <ol className="flex flex-col gap-3">
              {steps.map((step, index) => (
                <li key={`${index}-${step}`} className="flex gap-3">
                  <span>{index + 1}.</span>
                  <span className="min-w-0" dir="auto">
                    {step}
                  </span>
                </li>
              ))}
            </ol>
          ) : (
            <p>{t('portal.pages_public_exercise_share_page.your_therapist_will_show_you_how_to_do_this')}</p>
          )}
        </Card>
      )}
      {hasMedia && steps.length > 0 ? (
        <Card title={t('portal.pages_public_exercise_share_page.how_to_do_it')}>
          <ol className="flex flex-col gap-3">
            {steps.map((step, index) => (
              <li key={`${index}-${step}`} className="flex gap-3">
                <span>{index + 1}.</span>
                <span className="min-w-0" dir="auto">
                  {step}
                </span>
              </li>
            ))}
          </ol>
        </Card>
      ) : null}
      <p>{t('portal.pages_public_exercise_share_page.if_pain_gets_worse_stop_and_call_your')}</p>
    </PublicShell>
  );
}
