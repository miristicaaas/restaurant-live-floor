import type { QueryClient } from '@tanstack/react-query';
import type { Session, User } from './types';

/**
 * Mengganti pengguna yang aktif dan membuang data milik pengguna sebelumnya.
 * Query sesi sengaja diperbarui, bukan dihapus: client.clear() memutus SessionGate dari cache
 * sehingga layar tidak berpindah setelah masuk atau keluar.
 */
export function setSession(client: QueryClient, user: User | null) {
  client.removeQueries({ predicate: (query) => query.queryKey[0] !== 'session' });
  client.setQueryData<Session>(['session'], (session) => session && { ...session, user });
}
