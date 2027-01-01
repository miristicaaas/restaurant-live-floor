import { describe, expect, it } from 'vitest';
import { attention, toPlanTable } from './floorView';
import type { Floor, FloorTable, Visit } from './types';

const NOW = Date.parse('2027-01-06T12:00:00Z');
const ago = (minutes: number) => new Date(NOW - minutes * 60_000).toISOString();

const table = (id: number, changes: Partial<FloorTable> = {}): FloorTable => ({
  id, code: `A${id}`, area: 'Dalam', seats: 4, shape: 'square', x: 0, y: 0, width: 80, height: 80,
  status: 'free', dirty_since: null, visit_id: null, next_reservation: null, ...changes,
});
const visit = (id: number, changes: Partial<Visit> = {}): Visit => ({
  id, status: 'eating', table_ids: [id], table_codes: [`A${id}`], seats: 4, party_size: 2, seated_at: ago(30),
  waiting_since: null, waiter_called_at: null, bill_requested_at: null, bill: { subtotal: 0, service: 0, tax: 0, total: 0 }, orders: [], ...changes,
});
const floor = (tables: FloorTable[], visits: Visit[]): Floor => ({
  clock: { now: ago(0), speed: 1, simulated: false, running: false },
  crowd: { level: 'quiet', guests: 0, seats: 0, tables: 0, tables_occupied: 0, waits: {} },
  rules: { late_minutes: 20, long_stay_minutes: 120 }, tables, visits,
});

describe('denah', () => {
  it('menandai meja terlambat tepat saat batas waktunya lewat', () => {
    const tone = (minutes: number) => {
      const waiting = visit(1, { status: 'waiting', waiting_since: ago(minutes) });
      return toPlanTable(table(1, { status: 'waiting' }), waiting, floor([], [waiting]), NOW).tone;
    };
    expect([tone(19), tone(20)]).toEqual(['waiting', 'late']);
  });

  it('menampilkan jam reservasi pada meja yang dipesan', () => {
    const booked = table(1, {
      status: 'reserved',
      next_reservation: { id: 1, code: 'X', name: 'Nadia', phone: '', party_size: 2, dining_table_id: 1, status: 'booked', starts_at: '2027-01-06T12:30:00Z', ends_at: '2027-01-06T13:30:00Z' },
    });
    expect(toPlanTable(booked, undefined, floor([], []), NOW).line).toBe('19.30');
  });

  it('membagi tamu ke kursi meja gabungan', () => {
    const merged = visit(1, { table_ids: [1, 2], seats: 8, party_size: 7 });
    expect(toPlanTable(table(1), merged, floor([], [merged]), NOW).guests).toBe(4);
  });

  it('mengurutkan hal mendesak dulu, lalu yang paling lama menunggu', () => {
    const list = attention(floor(
      [table(3, { dirty_since: ago(50) })],
      [visit(1, { bill_requested_at: ago(4) }), visit(2, { waiter_called_at: ago(1) })],
    ), NOW);
    expect(list.map((item) => item.title)).toEqual(['Meja A2 memanggil pelayan', 'Meja A3 perlu dibersihkan', 'Meja A1 minta bon']);
  });
});
