import { clockTime, duration, minutesSince, TABLE_STATUS } from './format';
import type { PlanTable } from './Plan';
import type { Floor, FloorTable, Visit } from './types';

export type Attention = { key: string; tableId: number; title: string; detail: string; urgent: boolean; since: number };

const readyCount = (visit: Visit) => visit.orders.flatMap((order) => order.items).filter((item) => item.status === 'ready').reduce((sum, item) => sum + item.quantity, 0);
export const isLate = (visit: Visit, floor: Floor, now: number) => visit.waiting_since !== null && minutesSince(visit.waiting_since, now) >= floor.rules.late_minutes;

export function toPlanTable(table: FloorTable, visit: Visit | undefined, floor: Floor, now: number): PlanTable {
  const late = visit ? isLate(visit, floor, now) : false;
  // Tamu di meja gabungan dibagi rata menurut kursinya, hanya untuk menggambar kursi yang terisi.
  const guests = visit ? Math.ceil((visit.party_size * table.seats) / visit.seats) : 0;
  const line = visit ? duration(minutesSince(visit.seated_at, now))
    : table.status === 'reserved' && table.next_reservation ? clockTime(table.next_reservation.starts_at)
      : table.status === 'dirty' ? 'kotor' : undefined;
  const status = late ? 'Makanan terlambat' : TABLE_STATUS[table.status];
  return {
    shape: table, tone: late ? 'late' : table.status, guests,
    line: line === 'baru saja' ? 'baru' : line,
    alert: !!visit && (!!visit.waiter_called_at || readyCount(visit) > 0),
    label: `Meja ${table.code}, ${status}${visit ? `, ${visit.party_size} tamu` : `, ${table.seats} kursi`}${line ? `, ${line}` : ''}`,
  };
}

/** Hal yang perlu dikerjakan pelayan sekarang, yang mendesak dan paling lama di atas. */
export function attention(floor: Floor, now: number): Attention[] {
  const list: Attention[] = [];
  for (const visit of floor.visits) {
    const tableId = visit.table_ids[0]!;
    const name = `Meja ${visit.table_codes.join(' + ')}`;
    const add = (kind: string, title: string, since: string, urgent = false) =>
      list.push({ key: `${kind}-${visit.id}`, tableId, title: `${name} ${title}`, detail: duration(minutesSince(since, now)), urgent, since: Date.parse(since) });
    const ready = visit.orders.flatMap((order) => order.items).filter((item) => item.status === 'ready');

    if (visit.waiter_called_at) add('call', 'memanggil pelayan', visit.waiter_called_at, true);
    if (isLate(visit, floor, now)) add('late', 'menunggu makanan terlalu lama', visit.waiting_since!, true);
    if (ready.length > 0) add('ready', `punya ${readyCount(visit)} pesanan siap diantar`, ready[0]!.ready_at ?? visit.seated_at);
    if (visit.bill_requested_at) add('bill', 'minta bon', visit.bill_requested_at);
    if (minutesSince(visit.seated_at, now) >= floor.rules.long_stay_minutes) add('long', 'sudah duduk sangat lama', visit.seated_at);
  }
  for (const table of floor.tables) {
    if (table.dirty_since) {
      list.push({ key: `dirty-${table.id}`, tableId: table.id, title: `Meja ${table.code} perlu dibersihkan`, detail: duration(minutesSince(table.dirty_since, now)), urgent: false, since: Date.parse(table.dirty_since) });
    }
  }
  return list.sort((a, b) => Number(b.urgent) - Number(a.urgent) || a.since - b.since);
}
