import { useTheme } from '../lib/theme/useTheme';
import type { ShellData } from '../lib/shell/types';
import { AppShell } from './shared/AppShell';
import { ShellFrame } from './shared/ShellFrame';

/** Admin chrome: no top bar, so pages start at the top. The theme (Colored / White / Dark) is picked on the settings page. */
export function AdminShell() {
  return (
    <ShellFrame panel="admin" brand="TheraLink">
      {(shell) => <AdminChrome shell={shell} />}
    </ShellFrame>
  );
}

function AdminChrome({ shell }: { shell: ShellData }) {
  const { theme } = useTheme('admin');

  return <AppShell shell={shell} width="default" header="none" theme={theme} mobile="more" />;
}
