import { useEffect, useState, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import axios from 'axios';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { MediaCard } from '../../components/ui/MediaCard';
import { spaConfig } from '../../lib/spaConfig';
import { PublicShell } from '../../shells/PublicLayout';
import { ErrorPage } from './ErrorPage';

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

  if (payload.found !== true) {
    return <ErrorPage code="404" />;
  }

  const steps = payload.steps ?? [];
  const hasMedia = payload.has_media === true;

  return (
    <PublicShell>
      <header className="flex w-full">
        <span className="flex items-center overflow-hidden">
          <img src="/Images/Logo-dashboards.webp" alt={appName} decoding="async" />
        </span>
      </header>
      {hasMedia ? (
        <MediaCard
          image={`/e/${token}/media`}
          title={payload.name ?? ''}
          meta={
            <Button variant="primary" type="button" onClick={() => { window.location.assign(`/e/${token}/download`); }}>
              Save to phone
            </Button>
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
            <p>Your therapist will show you how to do this one.</p>
          )}
        </Card>
      )}
      {hasMedia && steps.length > 0 ? (
        <Card title="How to do it">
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
      <p>If pain gets worse, stop and call your therapist.</p>
    </PublicShell>
  );
}
