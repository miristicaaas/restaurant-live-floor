import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { get, put } from '../api';
import { useNow } from '../clock';
import { Failure, Loading, Problem } from '../components';
import { clockTime, duration, ITEM_STATUS, minutesSince } from '../format';
import { usePolling } from '../live';
import type { ItemStatus, Kitchen } from '../types';

const NEXT: Partial<Record<ItemStatus, { to: ItemStatus; label: string }>> = {
  queued: { to: 'cooking', label: 'Masak' },
  cooking: { to: 'ready', label: 'Siap' },
};

export function KitchenPage() {
  const client = useQueryClient();
  const query = useQuery({ queryKey: ['kitchen'], queryFn: () => get<Kitchen>('kitchen'), refetchInterval: usePolling() });
  const now = useNow(query.data?.clock, query.dataUpdatedAt);
  const change = useMutation({
    mutationFn: ([path, body]: [string, unknown]) => put(path, body),
    onSettled: () => client.invalidateQueries({ queryKey: ['kitchen'] }),
  });
  if (query.isPending) return <Loading />;
  if (query.isError) return <Failure error={query.error} retry={() => void query.refetch()} />;
  const { orders, menu, rules } = query.data;
  const toCook = orders.flatMap((order) => order.items).filter((item) => item.status in NEXT).reduce((sum, item) => sum + item.quantity, 0);

  return (
    <main className="kitchen">
      <section>
        <header><h1>{toCook === 0 ? 'Dapur kosong' : `${toCook} porsi lagi`}</h1><time>{clockTime(now)}</time></header>
        <Problem error={change.error} />
        <ol className="tickets">
          {orders.map((order) => {
            const age = minutesSince(order.placed_at, now);
            const queued = order.items.some((item) => item.status === 'queued');
            const unfinished = order.items.some((item) => item.status in NEXT);
            return (
              <li key={order.id} className={age >= rules.late_minutes && unfinished ? 'ticket is-late' : 'ticket'}>
                <header><h2>{order.table_codes.join(' + ')}</h2><span>{duration(age)}</span></header>
                <ul>
                  {order.items.filter((item) => item.status !== 'cancelled').map((item) => {
                    const next = NEXT[item.status];
                    return (
                      <li key={item.id} className={`is-${item.status}`}>
                        <b>{item.quantity}</b><span>{item.name}{item.note && <em>{item.note}</em>}</span>
                        {next ? <button type="button" onClick={() => change.mutate([`order-items/${item.id}`, { status: next.to }])} aria-label={`${next.label} ${item.name}`}>{next.label}</button>
                          : <small>{ITEM_STATUS[item.status]}</small>}
                      </li>
                    );
                  })}
                </ul>
                {unfinished && <button type="button" className="button main wide" onClick={() => change.mutate([`orders/${order.id}`, { status: queued ? 'cooking' : 'ready' }])}>{queued ? 'Masak semua' : 'Semua siap'}</button>}
              </li>
            );
          })}
        </ol>
        {orders.length === 0 && <p className="state">Pesanan baru akan muncul di sini dengan sendirinya.</p>}
      </section>
      <aside>
        <h2>Ketersediaan menu</h2>
        <p>Menu yang dimatikan langsung tidak bisa dipesan di semua meja.</p>
        <ul className="switches">
          {menu.map((item) => (
            <li key={item.id}>
              <label>
                <span>{item.name}</span>
                <input type="checkbox" role="switch" checked={item.is_available} onChange={(event) => change.mutate([`menu/${item.id}`, { is_available: event.target.checked }])} />
              </label>
            </li>
          ))}
        </ul>
      </aside>
    </main>
  );
}
