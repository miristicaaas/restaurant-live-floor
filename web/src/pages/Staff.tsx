import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Navigate, NavLink, Route, Routes } from 'react-router';
import { post } from '../api';
import { useSession } from '../session';
import { setSession } from '../sessionCache';
import type { Role } from '../types';
import { FloorPage } from './FloorPage';
import { KitchenPage } from './KitchenPage';
import { Login } from './Login';
import { QrPage } from './QrPage';
import { ReservationsPage } from './ReservationsPage';

const TABS: { to: string; label: string; roles: Role[] }[] = [
  { to: '/staf/denah', label: 'Denah', roles: ['manager', 'floor'] },
  { to: '/staf/dapur', label: 'Dapur', roles: ['manager', 'kitchen'] },
  { to: '/staf/reservasi', label: 'Reservasi', roles: ['manager', 'floor'] },
  { to: '/staf/qr', label: 'Kode QR', roles: ['manager', 'floor'] },
];

export default function Staff() {
  const { user, app } = useSession();
  const client = useQueryClient();
  const logout = useMutation({ mutationFn: () => post('logout'), onSettled: () => setSession(client, null) });
  if (!user) return <Login />;
  const tabs = TABS.filter((tab) => tab.roles.includes(user.role));
  const allowed = (path: string) => tabs.some((tab) => tab.to === path);

  return (
    <div className="staff">
      <header className="staff-bar">
        <NavLink to="/" className="brand">{app.name}</NavLink>
        <nav aria-label="Layar staf">{tabs.map((tab) => <NavLink key={tab.to} to={tab.to}>{tab.label}</NavLink>)}</nav>
        <div className="who"><span>{user.name}</span><button type="button" className="button quiet" onClick={() => logout.mutate()}>Keluar</button></div>
      </header>
      <Routes>
        {allowed('/staf/denah') && <Route path="denah" element={<FloorPage />} />}
        {allowed('/staf/dapur') && <Route path="dapur" element={<KitchenPage />} />}
        {allowed('/staf/reservasi') && <Route path="reservasi" element={<ReservationsPage />} />}
        {allowed('/staf/qr') && <Route path="qr" element={<QrPage />} />}
        <Route path="*" element={<Navigate to={tabs[0]!.to} replace />} />
      </Routes>
    </div>
  );
}
