import { useEffect, useState, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import axios from 'axios';
import { spaConfig } from '../../lib/spaConfig';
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

    void axios.get<Payload>(`/e/${token}`, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      validateStatus: (status) => status < 500,
    }).then((response) => {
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
    <main className="mx-auto flex min-h-screen w-full max-w-xl flex-col px-4 pb-10 pt-5 sm:px-6 sm:pt-8">
      <header className="mb-5 sm:mb-7">
        <span className="flex h-[2.45rem] w-[10.75rem] items-center overflow-hidden" dir="ltr">
          <img src="/Images/Logo-dashboards.webp" alt={appName} className="block h-[2.3rem] w-auto max-w-none origin-left scale-[2.1]" decoding="async" />
        </span>
      </header>
      <article className="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-black/5">
        <h1 dir="auto" className="px-5 pt-5 text-2xl font-bold leading-tight sm:px-7 sm:pt-7 sm:text-3xl">{payload.name}</h1>
        {hasMedia && (
          <>
            <div className="mt-4 bg-white px-3 sm:px-7">
              <img
                src={`/e/${token}/media`}
                alt={`Animation of ${payload.name ?? ''}`}
                className="mx-auto block aspect-square w-full max-w-md object-contain"
                decoding="async"
              />
            </div>
            <div className="px-5 pt-4 sm:px-7">
              <a
                href={`/e/${token}/download`}
                download
                className="flex w-full items-center justify-center rounded-xl bg-tl-blue px-5 py-3.5 text-base font-semibold text-white shadow-sm transition hover:bg-tl-blue-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-tl-blue sm:w-auto"
              >Save to phone</a>
            </div>
          </>
        )}
        <div className="px-5 pb-6 pt-6 sm:px-7 sm:pb-8">
          {steps.length > 0 ? (
            <>
              <h2 className="text-xs font-semibold uppercase tracking-wider text-tl-muted">How to do it</h2>
              <ol className="mt-3 space-y-3">
                {steps.map((step, index) => (
                  <li key={`${index}-${step}`} className="flex gap-3 text-base leading-relaxed">
                    <span className="w-6 shrink-0 font-bold text-tl-blue-dark">{index + 1}.</span>
                    <span dir="auto" className="min-w-0 flex-1">{step}</span>
                  </li>
                ))}
              </ol>
            </>
          ) : !hasMedia ? (
            <p className="text-base text-tl-muted">Your therapist will show you how to do this one.</p>
          ) : null}
        </div>
      </article>
      <p className="mt-6 text-center text-sm text-tl-muted">If pain gets worse, stop and call your therapist.</p>
    </main>
  );
}
