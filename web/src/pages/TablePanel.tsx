import { useMutation, useQuery } from '@tanstack/react-query';
import { useRef, useState } from 'react';
import { get, post, put } from '../api';
import { Problem, Sheet, Stepper } from '../components';
import { isLate } from '../floorView';
import { clockTime, duration, minutesSince, money, TABLE_STATUS } from '../format';
import { cartCount, cartLines, cartTotal, MenuPicker, type Cart } from '../MenuPicker';
import { BillTable, OrderList } from '../OrderList';
import type { Floor, FloorTable, MenuItem, Visit } from '../types';
import { uuid } from '../uuid';
import type { Picking } from './FloorPage';

const PAYMENTS = [['qris', 'QRIS'], ['card', 'Kartu'], ['cash', 'Tunai']] as const;
type Props = { table: FloorTable; visit: Visit | undefined; floor: Floor; now: number; onPick: (picking: Picking) => void; onChanged: () => void; onClose: () => void };

export function TablePanel({ table, visit, floor, now, onPick, onChanged, onClose }: Props) {
  const action = useMutation({ mutationFn: (run: () => Promise<unknown>) => run(), onSettled: onChanged });
  const run = (path: string, body?: unknown) => action.mutate(() => post(path, body));
  const status = visit?.status ?? table.status;
  const late = !!visit && isLate(visit, floor, now);
  return (
    <>
      <header>
        <h2>Meja {visit && visit.table_codes.length > 1 ? visit.table_codes.join(' + ') : table.code}</h2>
        <button type="button" className="button quiet" onClick={onClose}>Tutup</button>
      </header>
      <p className={`badge tone-${late ? 'late' : status}`}>{late ? 'Makanan terlambat' : TABLE_STATUS[status]}</p>
      {visit
        ? <Occupied table={table} visit={visit} now={now} run={run} busy={action.isPending} onPick={onPick} onChanged={onChanged}
            onServe={(id) => action.mutate(() => put(`order-items/${id}`, { status: 'served' }))} />
        : <Empty table={table} now={now} run={run} busy={action.isPending} />}
      <Problem error={action.error} />
    </>
  );
}

type Run = { run: (path: string, body?: unknown) => void; busy: boolean };

function Empty({ table, now, run, busy }: { table: FloorTable; now: number } & Run) {
  const [party, setParty] = useState(Math.min(2, table.seats));
  const next = table.next_reservation;
  if (table.dirty_since) {
    return (
      <>
        <p>Ditinggalkan {duration(minutesSince(table.dirty_since, now))} lalu.</p>
        <button type="button" className="button main wide" disabled={busy} onClick={() => run(`tables/${table.id}/clean`)}>Sudah bersih</button>
      </>
    );
  }
  return (
    <>
      <dl className="facts"><div><dt>Kursi</dt><dd>{table.seats}</dd></div><div><dt>Area</dt><dd>{table.area}</dd></div></dl>
      {next && (
        <section className="booking">
          <h3>{next.name}, {next.party_size} tamu</h3>
          <p>Dipesan untuk pukul {clockTime(next.starts_at)}.</p>
          <button type="button" className="button main wide" disabled={busy} onClick={() => run(`reservations/${next.id}/seat`)}>Tamu reservasi datang</button>
        </section>
      )}
      <h3>{next ? 'Tamu tanpa reservasi' : 'Dudukkan tamu'}</h3>
      <div className="inline">
        <Stepper label="tamu" min={1} max={table.seats} value={party} onChange={setParty} />
        <button type="button" className={next ? 'button' : 'button main'} disabled={busy} onClick={() => run('visits', { table_ids: [table.id], party_size: party })}>Dudukkan</button>
      </div>
    </>
  );
}

function Occupied({ table, visit, now, run, busy, onPick, onChanged, onServe }: {
  table: FloorTable; visit: Visit; now: number; onPick: (picking: Picking) => void; onChanged: () => void; onServe: (itemId: number) => void;
} & Run) {
  const [ordering, setOrdering] = useState(false);
  const path = `visits/${visit.id}`;
  const pick = (action: Picking['action']) => onPick({ visitId: visit.id, action, needed: visit.party_size });
  return (
    <>
      <dl className="facts">
        <div><dt>Duduk sejak</dt><dd>{clockTime(visit.seated_at)}</dd></div>
        <div><dt>Lama duduk</dt><dd>{duration(minutesSince(visit.seated_at, now))}</dd></div>
        <div><dt>Tamu</dt><dd>{visit.party_size} dari {visit.seats} kursi</dd></div>
      </dl>
      {visit.waiter_called_at && <button type="button" className="button urgent wide" disabled={busy} onClick={() => run(`${path}/answer`)}>Tamu memanggil, sudah dihampiri</button>}
      {visit.orders.length > 0 ? <OrderList orders={visit.orders} onServe={onServe} /> : <p>Belum memesan.</p>}
      <button type="button" className={`button wide${visit.orders.length ? '' : ' main'}`} onClick={() => setOrdering(true)}>Tambah pesanan</button>
      {visit.bill.subtotal > 0 && (
        <section className="pay">
          <BillTable bill={visit.bill} />
          {visit.status !== 'bill' && <button type="button" className="button wide" disabled={busy} onClick={() => run(`${path}/bill`)}>Siapkan bon</button>}
          {visit.status === 'bill' && (
            <div className="inline" role="group" aria-label="Bayar dengan">
              {PAYMENTS.map(([method, label]) => <button key={method} type="button" className="button main" disabled={busy} onClick={() => run(`${path}/close`, { payment_method: method })}>{label}</button>)}
            </div>
          )}
        </section>
      )}
      <div className="inline more">
        <button type="button" className="button small" onClick={() => pick('move')}>Pindah meja</button>
        <button type="button" className="button small" onClick={() => pick('merge')}>Gabung meja</button>
        {visit.table_ids.length > 1 && <button type="button" className="button small" disabled={busy} onClick={() => run(`${path}/split`, { table_id: table.id })}>Lepas {table.code}</button>}
        {visit.orders.length === 0 && <button type="button" className="button small" disabled={busy} onClick={() => run(`${path}/close`)}>Batal duduk</button>}
      </div>
      {ordering && <StaffOrder visit={visit} onClose={() => setOrdering(false)} onDone={() => { setOrdering(false); onChanged(); }} />}
    </>
  );
}

function StaffOrder({ visit, onClose, onDone }: { visit: Visit; onClose: () => void; onDone: () => void }) {
  const menu = useQuery({ queryKey: ['menu'], queryFn: () => get<{ menu: MenuItem[] }>('public/menu') });
  const [cart, setCart] = useState<Cart>({});
  const key = useRef(uuid());
  const send = useMutation({ mutationFn: () => post(`visits/${visit.id}/orders`, { client_key: key.current, items: cartLines(cart) }), onSuccess: onDone, onError: () => void menu.refetch() });
  const items = menu.data?.menu ?? [];
  return (
    <Sheet title={`Pesanan meja ${visit.table_codes.join(' + ')}`} onClose={onClose}>
      <MenuPicker menu={items} cart={cart} onChange={setCart} />
      <div className="sheet-foot">
        <Problem error={send.error} />
        <button type="button" className="button main wide" disabled={cartCount(cart) === 0 || send.isPending} onClick={() => send.mutate()}>Kirim ke dapur, {money(cartTotal(cart, items))}</button>
      </div>
    </Sheet>
  );
}
