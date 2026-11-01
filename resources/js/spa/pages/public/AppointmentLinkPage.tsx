import { useEffect, useState, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import axios from 'axios';

type Copy = {
  title: string;
  map_lead: string;
  contact_lead: string;
  address: string;
  phone: string;
  call: string;
  whatsapp: string;
  no_details: string;
  gone_title: string;
  gone_lead: string;
};

type Payload = {
  found?: boolean;
  location_name?: string | null;
  address?: string | null;
  phone_display?: string | null;
  phone_e164?: string | null;
  copy?: { en: Copy; ar: Copy };
  redirect?: string;
};

async function load(purpose: 'map' | 'contact', code: string): Promise<Payload> {
  const response = await axios.get<Payload>(`/${purpose}/${code}`, {
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    validateStatus: (status) => status < 500,
  });

  return response.data ?? {};
}

export function AppointmentLinkPage({ purpose }: { purpose: 'map' | 'contact' }): ReactNode {
  const { code = '' } = useParams();
  const [payload, setPayload] = useState<Payload | null>(null);

  useEffect(() => {
    let cancelled = false;

    void load(purpose, code).then((data) => {
      if (cancelled) {
        return;
      }

      if (data.redirect) {
        window.location.replace(data.redirect);
        return;
      }

      setPayload(data);
    });

    return () => {
      cancelled = true;
    };
  }, [purpose, code]);

  if (payload?.redirect || payload === null) {
    return null;
  }

  const found = payload.found === true;
  const hasDetails = payload.address != null || payload.phone_display != null;
  const lead = purpose === 'map' ? 'map_lead' : 'contact_lead';

  return (
    <main className="tlb-gutter mx-auto w-full max-w-[640px] flex-1 py-8" id="main-content">
      {(['en', 'ar'] as const).map((lang) => {
        const copy = payload.copy?.[lang];

        if (!copy) {
          return null;
        }

        return (
          <section key={lang} className="tlb-card mb-4 p-5" lang={lang} dir={lang === 'ar' ? 'rtl' : 'ltr'} data-lang={lang}>
            {!found ? (
              <>
                <h1 className="mb-2 text-xl leading-tight font-bold">{copy.gone_title}</h1>
                <p className="m-0 text-tl-muted">{copy.gone_lead}</p>
              </>
            ) : (
              <>
                <h1 className="mb-2 text-xl leading-tight font-bold">{copy.title}</h1>
                {!hasDetails ? (
                  <p className="m-0 text-tl-muted">{copy.no_details}</p>
                ) : (
                  <>
                    <p className="mb-4 text-tl-muted">{copy[lead]}</p>
                    {payload.location_name != null && <p className="mb-1 font-bold">{payload.location_name}</p>}
                    {payload.address != null && (
                      <p className="mb-3"><span className="text-tl-muted">{copy.address}:</span> {payload.address}</p>
                    )}
                    {payload.phone_display != null && (
                      <>
                        <p className="mb-3"><span className="text-tl-muted">{copy.phone}:</span> <span dir="ltr">{payload.phone_display}</span></p>
                        {payload.phone_e164 != null && (
                          <p className="m-0 flex flex-wrap gap-2">
                            <a className="tlb-btn tlb-btn--secondary" href={`tel:${payload.phone_e164}`}>{copy.call}</a>
                            <a className="tlb-btn tlb-btn--secondary" href={`https://wa.me/${payload.phone_e164.replace(/^\+/, '')}`} rel="noopener noreferrer">{copy.whatsapp}</a>
                          </p>
                        )}
                      </>
                    )}
                  </>
                )}
              </>
            )}
          </section>
        );
      })}
    </main>
  );
}
