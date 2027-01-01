import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { get, post } from '../api';
import { useNow } from '../clock';
import { Failure, Loading, Problem } from '../components';
import { attention, isLate, toPlanTable } from '../floorView';
import { CROWD, clockTime, TABLE_STATUS } from '../format';
import { useIsLive, usePolling } from '../live';
import { Plan } from '../Plan';
import { useSession } from '../session';
import type { Clock, Floor, TableStatus } from '../types';
import { NewParty } from './NewParty';
import { TablePanel } from './TablePanel';

export type Picking = { visitId: number; action: 'move' | 'merge'; needed: number };
const LEGEND = ['seated', 'waiting', 'eating', 'bill', 'reserved', 'dirty', 'free'] as const satisfies TableStatus[];

export function FloorPage() {
  const query = useQuery({ queryKey: ['floor'], queryFn: () => get<Floor>('floor'), refetchInterval: usePolling() });
  if (query.isPending) return <Loading />;
  if (query.isError) return <Failure error={query.error} retry={() => void query.refetch()} />;
  return <FloorView floor={query.data} receivedAt={query.dataUpdatedAt} />;
}

function FloorView({ floor, receivedAt }: { floor: Floor; receivedAt: number }) {
  const client = useQueryClient();
  const now = useNow(floor.clock, receivedAt);
  const [selected, setSelected] = useState<number | null>(null);
  const [picking, setPicking] = useState<Picking | null>(null);
  const [welcoming, setWelcoming] = useState(false);
  const refresh = () => client.invalidateQueries({ queryKey: ['floor'] });
  const change = useMutation({
    mutationFn: (tableId: number) => post(`visits/${picking!.visitId}/${picking!.action}`, { table_id: tableId }),
    onSuccess: (_, tableId) => { setPicking(null); setSelected(tableId); },
    onSettled: refresh,
  });

  const visitOf = (tableId: number) => floor.visits.find((visit) => visit.table_ids.includes(tableId));
  const canPick = (table: Floor['tables'][number]) =>
    (table.status === 'free' || table.status === 'reserved') && (picking?.action !== 'move' || table.seats >= picking.needed);
  const table = floor.tables.find((item) => item.id === selected);
  const links = floor.visits.flatMap((visit) => visit.table_ids.slice(1).map((id, index) => ({
    from: floor.tables.find((item) => item.id === visit.table_ids[index])!, to: floor.tables.find((item) => item.id === id)!,
    tone: isLate(visit, floor, now) ? 'late' : visit.status,
  })));
  const choose = (id: number) => {
    if (picking) return change.mutate(id);
    setWelcoming(false);
    setSelected(id === selected ? null : id);
  };
  const close = () => { setSelected(null); setWelcoming(false); setPicking(null); change.reset(); };
  const todo = attention(floor, now);

  return (
    <main className="floor">
      <section className="floor-plan">
        <header>
          <div>
            <h1>{CROWD[floor.crowd.level]}</h1>
            <p>{floor.crowd.guests} tamu di {floor.crowd.tables_occupied} dari {floor.crowd.tables} meja</p>
          </div>
          <ClockControl clock={floor.clock} now={now} />
        </header>
        {picking && (
          <div className="picking" role="status">
            <p>{picking.action === 'move' ? 'Ketuk meja tujuan.' : 'Ketuk meja yang mau digabung.'}</p>
            <button type="button" className="button small" onClick={() => { setPicking(null); change.reset(); }}>Batal</button>
            <Problem error={change.error} />
          </div>
        )}
        <Plan label="Denah meja" selected={selected} onSelect={choose} links={links}
          tables={floor.tables.map((item) => ({ ...toPlanTable(item, visitOf(item.id), floor, now), disabled: !!picking && !canPick(item) }))} />
        <ul className="legend" aria-label="Keterangan warna">
          {LEGEND.map((status) => <li key={status} className={`tone-${status}`}>{TABLE_STATUS[status]}</li>)}
          <li className="tone-late">Terlambat</li>
        </ul>
      </section>
      <aside className="panel" data-open={table || welcoming ? '' : undefined}>
        {welcoming ? <NewParty onDone={(tableId) => { setWelcoming(false); setSelected(tableId); void refresh(); }} onClose={close} />
          : table ? <TablePanel key={table.id} table={table} visit={visitOf(table.id)} floor={floor} now={now} onPick={setPicking} onChanged={refresh} onClose={close} />
            : (
              <>
                <button type="button" className="button main wide" onClick={() => setWelcoming(true)}>Tamu baru datang</button>
                <h2>Perlu perhatian</h2>
                {todo.length === 0 && <p>Semua tamu sudah dilayani.</p>}
                <ul className="todo">
                  {todo.map((item) => (
                    <li key={item.key}>
                      <button type="button" className={item.urgent ? 'is-urgent' : undefined} onClick={() => setSelected(item.tableId)}><span>{item.title}</span><b>{item.detail}</b></button>
                    </li>
                  ))}
                </ul>
              </>
            )}
      </aside>
    </main>
  );
}

const SPEEDS = [30, 60, 120];

function ClockControl({ clock, now }: { clock: Clock; now: number }) {
  const { user, app } = useSession();
  const client = useQueryClient();
  const isLive = useIsLive();
  const refresh = () => client.invalidateQueries();
  const set = useMutation({ mutationFn: (body: { running: boolean; speed: number }) => post('simulation', body), onSettled: refresh });
  const reset = useMutation({ mutationFn: () => post('simulation/reset'), onSettled: refresh });
  const busy = set.isPending || reset.isPending; // Menjalankan simulasi saat data sedang diulang akan saling menimpa.

  return (
    <div className="clock">
      <div><time>{clockTime(now)}</time><small>{isLive ? 'Tersambung langsung' : 'Diperbarui tiap 10 detik'}</small></div>
      {app.demo && user?.role === 'manager' && (
        <div className="sim" role="group" aria-label="Simulasi">
          {clock.running
            ? (
              <>
                {SPEEDS.map((speed) => <button key={speed} type="button" aria-pressed={clock.speed === speed} onClick={() => set.mutate({ running: true, speed })}>{speed}×</button>)}
                <button type="button" onClick={() => set.mutate({ running: false, speed: 1 })}>Hentikan</button>
              </>
            )
            : <button type="button" className="start" disabled={busy} onClick={() => set.mutate({ running: true, speed: 60 })}>Jalankan simulasi</button>}
          <button type="button" disabled={busy} onClick={() => reset.mutate()}>Ulang dari awal</button>
        </div>
      )}
    </div>
  );
}
