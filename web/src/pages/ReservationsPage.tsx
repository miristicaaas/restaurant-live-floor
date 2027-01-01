import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { get, post } from '../api';
import { Failure, Loading, Problem } from '../components';
import { clockTime, dayName, isoDate } from '../format';
import { usePolling } from '../live';
import type { Clock, Reservation } from '../types';

type Row = Reservation & { table: string };
const STATUS: Record<Reservation['status'], string> = { booked: 'Menunggu datang', seated: 'Sedang makan', completed: 'Selesai', cancelled: 'Dibatalkan', no_show: 'Tidak datang' };

export function ReservationsPage() {
  const client = useQueryClient();
  const query = useQuery({ queryKey: ['reservations'], queryFn: () => get<{ clock: Clock; reservations: Row[] }>('reservations'), refetchInterval: usePolling() });
  const change = useMutation({
    mutationFn: ({ id, action }: { id: number; action: 'seat' | 'cancel' | 'no-show' }) => post(`reservations/${id}/${action}`),
    onSettled: () => client.invalidateQueries({ queryKey: ['reservations'] }),
  });
  if (query.isPending) return <Loading />;
  if (query.isError) return <Failure error={query.error} retry={() => void query.refetch()} />;
  const today = isoDate(query.data.clock.now);
  const days = Map.groupBy(query.data.reservations, (item) => isoDate(item.starts_at));

  return (
    <main className="reservations">
      <h1>Reservasi</h1>
      <Problem error={change.error} />
      {days.size === 0 && <p>Belum ada reservasi. Tamu bisa memesan sendiri dari halaman utama.</p>}
      {[...days].map(([day, items]) => (
        <section key={day}>
          <h2>{day === today ? 'Hari ini' : dayName(items[0]!.starts_at)}</h2>
          <ul>
            {items.map((item) => (
              <li key={item.id} className={item.status === 'booked' ? undefined : 'is-done'}>
                <time>{clockTime(item.starts_at)}</time>
                <div><strong>{item.name}</strong><span>{item.party_size} tamu, meja {item.table}, {item.phone}</span></div>
                {item.status === 'booked' && day === today ? (
                  <div className="inline">
                    <button type="button" className="button main small" disabled={change.isPending} onClick={() => change.mutate({ id: item.id, action: 'seat' })}>Sudah datang</button>
                    <button type="button" className="button small" disabled={change.isPending} onClick={() => change.mutate({ id: item.id, action: 'no-show' })}>Tidak datang</button>
                  </div>
                ) : item.status === 'booked' ? <button type="button" className="button small" disabled={change.isPending} onClick={() => change.mutate({ id: item.id, action: 'cancel' })}>Batalkan</button>
                  : <small>{STATUS[item.status]}</small>}
              </li>
            ))}
          </ul>
        </section>
      ))}
    </main>
  );
}
