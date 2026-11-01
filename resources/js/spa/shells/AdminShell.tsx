import { AppShell } from './shared/AppShell';
import { ShellFrame } from './shared/ShellFrame';

/** Admin chrome. The shell data supplies the nav and the logo. */
export function AdminShell() {
  return (
    <ShellFrame panel="admin" brand="TheraLink">
      {(shell) => <AppShell shell={shell} width="default" showSearch mobile="more" />}
    </ShellFrame>
  );
}
