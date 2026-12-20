import { useEffect, useState, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import axios from 'axios';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { PublicShell } from '../../shells/PublicLayout';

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
    <PublicShell>
      <main className="flex w-full flex-col gap-4" id="main-content">
        {(['en', 'ar'] as const).map((lang) => {
          const copy = payload.copy?.[lang];

          if (!copy) {
            return null;
          }

          const items = [];

          if (payload.location_name != null) {
            items.push({ label: copy.title, value: payload.location_name });
          }

          if (payload.address != null) {
            items.push({ label: copy.address, value: payload.address });
          }

          if (payload.phone_display != null) {
            items.push({ label: copy.phone, value: <span dir="ltr">{payload.phone_display}</span> });
          }

          return (
            <Card key={lang} title={!found ? copy.gone_title : copy.title} subtitle={!found ? copy.gone_lead : hasDetails ? copy[lead] : copy.no_details}>
              <div className="flex flex-col gap-3" lang={lang} dir={lang === 'ar' ? 'rtl' : 'ltr'} data-lang={lang}>
                {found && hasDetails ? <DescriptionList items={items} /> : null}
                {found && hasDetails && payload.phone_e164 != null ? (
                  <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" type="button" onClick={() => { window.location.assign(`tel:${payload.phone_e164}`); }}>
                      {copy.call}
                    </Button>
                    <Button
                      variant="secondary"
                      type="button"
                      onClick={() => window.open(`https://wa.me/${payload.phone_e164!.replace(/^\+/, '')}`, '_blank', 'noopener,noreferrer')}
                    >
                      {copy.whatsapp}
                    </Button>
                  </div>
                ) : null}
              </div>
            </Card>
          );
        })}
      </main>
    </PublicShell>
  );
}
