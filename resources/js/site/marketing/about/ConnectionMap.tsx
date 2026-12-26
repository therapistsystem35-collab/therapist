import type { ComponentType, SVGProps } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { CalendarDaysIcon, ClipboardDocumentListIcon, DocumentChartBarIcon, IdentificationIcon, UserCircleIcon, UserIcon } from './icons';

type Node = { key: string; person: boolean; icon: ComponentType<SVGProps<SVGSVGElement>> };

const BEFORE_HUB: Node[] = [
  { key: 'patient', person: true, icon: UserIcon },
  { key: 'therapist', person: true, icon: UserCircleIcon },
];

const AFTER_HUB: Node[] = [
  { key: 'appointments', person: false, icon: CalendarDaysIcon },
  { key: 'records', person: false, icon: IdentificationIcon },
  { key: 'sessions', person: false, icon: ClipboardDocumentListIcon },
  { key: 'reports', person: false, icon: DocumentChartBarIcon },
];

function MapNode({ node }: { node: Node }) {
  const { t } = useT();
  const Icon = node.icon;

  return (
    <div className={`tl-connection-map__node tl-connection-map__node--${node.person ? 'person' : 'support'} tl-connection-map__node--${node.key}`} data-connection-node aria-hidden="true">
      <Icon className="tl-about-icon" />
      <span>{t(`marketing.about.map_${node.key}`)}</span>
    </div>
  );
}

/**
 * The hero connection map (P:about.blade.php:70-120): static markup with production's data-connection-* hooks.
 * enhance/about.ts measures the hub and the nodes and draws the arms into the two empty groups, so with JS off the map is
 * the hub and the six nodes, as in production.
 */
export function ConnectionMap() {
  const { t } = useT();

  return (
    <div className="tl-connection-map" role="img" aria-label={t('marketing.about.connection_map_aria_label')} data-connection-map>
      <svg className="tl-connection-map__paths" aria-hidden="true" focusable="false" data-connection-svg>
        <defs>
          <linearGradient id="about-connection-gradient" x1="0" y1="0" x2="1" y2="1">
            <stop className="tl-connection-map__stop tl-connection-map__stop--start" offset="0" />
            <stop className="tl-connection-map__stop tl-connection-map__stop--end" offset="1" />
          </linearGradient>
        </defs>
        <g data-connection-lines />
        <g data-connection-ends />
      </svg>

      {BEFORE_HUB.map((node) => <MapNode key={node.key} node={node} />)}
      <div className="tl-connection-map__hub" data-connection-hub aria-hidden="true">
        <img className="tl-connection-map__hub-logo" src="/Images/Logo-dashboards.svg" width={1400} height={371} alt={t('site.nav.logo_alt')} decoding="async" />
      </div>
      {AFTER_HUB.map((node) => <MapNode key={node.key} node={node} />)}
    </div>
  );
}
