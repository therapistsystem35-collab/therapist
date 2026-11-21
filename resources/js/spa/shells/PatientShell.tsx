import { ShellFrame } from './shared/ShellFrame';
import { PatientLayout } from './patient/PatientLayout';

/** Patient chrome: the production Filament look (sidebar, top bar, phone bottom nav) with the shared shell's data and realtime. */
export function PatientShell() {
  return (
    <ShellFrame panel="patient" brand="TheraLink · Patient Portal">
      {(shell) => <PatientLayout shell={shell} />}
    </ShellFrame>
  );
}
