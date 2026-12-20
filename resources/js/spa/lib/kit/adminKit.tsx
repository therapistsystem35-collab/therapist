import { createContext, useContext, type ReactNode } from 'react';

/*
 * The Admin panel's kit looks: 44px touch targets below 1024px, hit areas that do not move the layout, a lighter placeholder,
 * and a few focus rings the kit leaves off. They were `[data-portal="admin"]` rules in admin.css. The kit components read this
 * flag and add the looks in `components/ui/adminLooks.ts`; with no provider (Physio, Patient, Auth, Booking) they render
 * exactly what they always did. AdminShell is the one provider.
 */
const AdminKitContext = createContext(false);
const CompactAdminContext = createContext(false);

export function useCompactAdmin() {
  return useContext(CompactAdminContext);
}

export function AdminKitProvider({ children, compact = false }: { children: ReactNode; compact?: boolean }) {
  return (
    <AdminKitContext.Provider value>
      <CompactAdminContext.Provider value={compact}>{children}</CompactAdminContext.Provider>
    </AdminKitContext.Provider>
  );
}

/** True under the Admin shell. */
export function useAdminKit(): boolean {
  return useContext(AdminKitContext);
}
