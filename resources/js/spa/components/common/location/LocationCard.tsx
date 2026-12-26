import type { ReactNode } from 'react';
import { Icon, MapPinIcon } from '@/components/common/icons';
import { formatTelInputDisplay } from '@/lib/phone';

export interface LocationCardLabels {
  address: string;
  phone: string;
  map: string;
  viewOnMap: string;
  notSet: string;
}

/** The list of location cards. */
export function LocationList({ children }: { children?: ReactNode }) {
  return <ul className="m-0 grid list-none gap-3 p-0">{children}</ul>;
}

const UNSET = 'italic text-muted-foreground';

/**
 * One clinic location (main's `appt-location-row`): name and DEFAULT badge, then address, phone and map link, then the actions.
 * The layout follows the width of the card, not the screen: the actions sit beside the name from 34rem, otherwise they
 * form a 2-column grid (1 column below 24rem); the details are 1 column, 2 from 26rem and 3 from 40rem.
 * `actions` are the page's own buttons.
 */
export function LocationCard({ name, defaultLabel, address, phone, mapUrl, labels, actions }: {
  name: string;
  /** The badge text; set only for the default location. */
  defaultLabel?: string;
  address: string;
  phone: string;
  mapUrl?: string | null;
  labels: LocationCardLabels;
  actions: ReactNode;
}) {
  const addressText = address.trim();
  const phoneText = phone.trim();

  return (
    <li className="@container min-w-0">
      <div className="grid gap-[0.85rem] rounded-[18px] border border-[#e5edf3] bg-card p-4 dark:border-border @[34rem]:grid-cols-[minmax(0,1fr)_auto] @[34rem]:items-start">
        <div className="flex flex-wrap items-center gap-2 @[34rem]:col-start-1 @[34rem]:row-start-1">
          <h3 className="m-0 text-[0.98rem] leading-6 font-bold text-foreground [overflow-wrap:anywhere]">{name}</h3>
          {defaultLabel ? (
            <span className="inline-flex w-fit items-center whitespace-nowrap rounded-full bg-[#eaf3de] px-[0.6rem] py-[0.18rem] text-xs leading-normal font-bold uppercase tracking-[0.05em] text-[#3b6d11] dark:bg-success-pill dark:text-success-pill-foreground">{defaultLabel}</span>
          ) : null}
        </div>

        <dl className="mx-0 mt-[0.85rem] mb-0 grid grid-cols-1 gap-x-6 gap-y-[0.6rem] @[26rem]:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] @[34rem]:col-span-2 @[34rem]:row-start-2 @[40rem]:grid-cols-[minmax(0,1.5fr)_10.5rem_8rem]">
          <div className="min-w-0">
            <dt className="mb-[0.15rem] text-xs leading-normal font-semibold text-[#6b7280] dark:text-muted-foreground">{labels.address}</dt>
            <dd className={`m-0 text-[0.86rem] leading-[1.45] [overflow-wrap:break-word] ${addressText === '' ? UNSET : 'text-[#334155] dark:text-foreground'}`}>{addressText === '' ? labels.notSet : addressText}</dd>
          </div>
          <div className="min-w-0">
            <dt className="mb-[0.15rem] text-xs leading-normal font-semibold text-[#6b7280] dark:text-muted-foreground">{labels.phone}</dt>
            <dd className={`m-0 text-[0.86rem] leading-[1.45] ${phoneText === '' ? UNSET : 'text-[#334155] dark:text-foreground'}`}>
              {phoneText === '' ? labels.notSet : <bdi dir="ltr">{formatTelInputDisplay(phoneText)}</bdi>}
            </dd>
          </div>
          {mapUrl ? (
            <div className="min-w-0">
              <dt className="mb-[0.15rem] text-xs leading-normal font-semibold text-[#6b7280] dark:text-muted-foreground">{labels.map}</dt>
              <dd className="m-0 text-[0.86rem]">
                <a className="inline-flex items-center gap-[0.3rem] whitespace-nowrap font-semibold text-primary hover:underline dark:text-primary-ink" href={mapUrl} target="_blank" rel="noopener noreferrer">
                  <Icon icon={MapPinIcon} />
                  {labels.viewOnMap}
                </a>
              </dd>
            </div>
          ) : null}
        </dl>

        <div className="grid grid-cols-1 gap-[0.45rem] @[24rem]:grid-cols-2 @[34rem]:col-start-2 @[34rem]:row-start-1 @[34rem]:flex @[34rem]:flex-wrap @[34rem]:items-center @[34rem]:justify-end [&>*]:w-full @[34rem]:[&>*]:w-auto">{actions}</div>
      </div>
    </li>
  );
}
