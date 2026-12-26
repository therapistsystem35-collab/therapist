import type { RecentPatient } from '@/lib/api/physio/patients';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { Avatar } from '../Avatar';
import { Button } from '../Button';
import { ChevronDownIcon, ChevronRightIcon, HistoryIcon, Icon } from '../icons';
import { Ltr } from '../Ltr';
import { Popover } from '../Popover';

export function RecentPatientsMenu({ label, patients, profileUrl }: {
  label: string;
  patients: RecentPatient[];
  profileUrl: (id: string) => string;
}) {
  return (
    <Popover
      label={label}
      align="end"
      width="md"
      contentClassName="max-h-[min(24rem,var(--radix-popover-content-available-height))] overflow-y-auto overscroll-contain rounded-xl p-1.5"
      trigger={
        <Button
          touch
          variant="secondary"
          faceClassName="group aria-expanded:border-primary/40 aria-expanded:bg-primary/8 aria-expanded:text-primary-ink"
          icon={<span className="text-primary-ink"><Icon icon={HistoryIcon} /></span>}
        >
          {label}
          <span className="text-muted-foreground transition-transform group-aria-expanded:rotate-180 motion-reduce:transition-none">
            <Icon icon={ChevronDownIcon} />
          </span>
        </Button>
      }
    >
      <ul>
        {patients.map((patient) => (
          <li key={patient.id}>
            <PanelLink
              to={profileUrl(patient.id)}
              aria-label={patient.file_no ? `${patient.name} · ${patient.file_no}` : patient.name}
              className="group flex min-h-12 items-center gap-3 rounded-lg px-2.5 py-2 transition-colors hover:bg-primary/8 focus-visible:bg-primary/8 focus-visible:ring-2 focus-visible:ring-primary/50 focus-visible:outline-none"
            >
              <Avatar tone="primary" fallback={patient.initials} />
              <span className="flex min-w-0 flex-1 flex-col gap-0.5 [overflow-wrap:anywhere]">
                <span className="font-semibold text-foreground group-hover:text-primary-ink group-focus-visible:text-primary-ink">
                  <bdi>{patient.name}</bdi>
                </span>
                {patient.file_no ? (
                  <span className="text-xs text-muted-foreground tabular-nums"><Ltr>{patient.file_no}</Ltr></span>
                ) : null}
              </span>
              <span className="text-muted-foreground group-hover:text-primary-ink group-focus-visible:text-primary-ink">
                <Icon icon={ChevronRightIcon} mirrored />
              </span>
            </PanelLink>
          </li>
        ))}
      </ul>
    </Popover>
  );
}
