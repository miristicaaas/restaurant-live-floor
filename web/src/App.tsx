import { lazy, Suspense } from 'react';
import { Link, Route, Routes } from 'react-router';
import { Loading } from './components';
import { Home } from './pages/Home';
import { ReservationPage } from './pages/ReservationPage';
import { useSession } from './session';

// Tamu dan calon tamu tidak perlu mengunduh layar staf.
const Guest = lazy(() => import('./pages/Guest'));
const Staff = lazy(() => import('./pages/Staff'));

export function App() {
  const { app } = useSession();
  return (
    <Suspense fallback={<Loading />}>
      <title>{app.name}</title>
      <Routes>
        <Route path="/" element={<Home />} />
        <Route path="/reservasi/:code" element={<ReservationPage />} />
        <Route path="/meja/:token" element={<Guest />} />
        <Route path="/staf/*" element={<Staff />} />
        <Route path="*" element={<div className="state"><p>Halaman ini tidak ada.</p><Link className="button" to="/">Buka halaman utama</Link></div>} />
      </Routes>
    </Suspense>
  );
}
