import { useQuery } from '@tanstack/react-query';
import { createContext, useContext, type ReactNode } from 'react';
import { get } from './api';
import { Failure, Loading } from './components';
import { setTimezone } from './format';
import type { Session } from './types';

const SessionContext = createContext<Session | null>(null);

export function useSession(): Session {
  const session = useContext(SessionContext);
  if (!session) throw new Error('useSession dipakai di luar SessionGate');
  return session;
}

/** Mengambil sesi sekali saat aplikasi dibuka; semua halaman, termasuk halaman publik, membutuhkannya. */
export function SessionGate({ children }: { children: ReactNode }) {
  const session = useQuery({ queryKey: ['session'], queryFn: () => get<Session>('session'), staleTime: Infinity });
  if (session.isPending) return <Loading />;
  if (session.isError) return <Failure error={session.error} retry={() => void session.refetch()} />;
  setTimezone(session.data.app.timezone);
  return <SessionContext value={session.data}>{children}</SessionContext>;
}
