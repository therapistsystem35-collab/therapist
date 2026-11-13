import type { ReactNode } from 'react';
import { Card } from './Card';

/** A chart in a card: the kit Card with the chart's actions beside the title. Props: title, subtitle, actions, children (the chart canvas). */
export function ChartCard({ title, subtitle, actions, children }: { title: ReactNode; subtitle?: ReactNode; actions?: ReactNode; children?: ReactNode }) {
  return (
    <Card title={title} subtitle={subtitle} headerActions={actions}>
      {children}
    </Card>
  );
}
