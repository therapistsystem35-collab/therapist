export function installAdminAnalytics(): {
  destroy: () => void;
  renderSection: (section: string) => void;
  setSwitch: (name: string, key: string) => void;
};
