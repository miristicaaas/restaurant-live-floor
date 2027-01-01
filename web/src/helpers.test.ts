import { describe, expect, it } from 'vitest';
import { restaurantTime } from './clock';
import { duration, waitText } from './format';
import { cartLines, cartTotal, withoutSoldOut } from './MenuPicker';
import type { MenuItem } from './types';
import { uuid } from './uuid';

const item = (id: number, price: number, is_available = true): MenuItem => ({ id, name: `Menu ${id}`, category: 'main', description: '', price, prep_minutes: 5, photo: '', is_available });

describe('jam restoran', () => {
  it('berjalan sesuai kecepatan simulasi sejak data diterima', () => {
    const clock = { now: '2027-01-06T12:00:00.000Z', speed: 60, simulated: true, running: true };
    expect(new Date(restaurantTime(clock, 1_000, 3_000)).toISOString()).toBe('2027-01-06T12:02:00.000Z');
  });
});

describe('keranjang', () => {
  const cart = { 1: { quantity: 2, note: '  ' }, 2: { quantity: 1, note: 'Tidak pedas' }, 3: { quantity: 0, note: '' } };

  it('menghitung total dan hanya mengirim menu yang dipilih', () => {
    expect(cartTotal(cart, [item(1, 10_000), item(2, 5_000), item(3, 99_000)])).toBe(25_000);
    expect(cartLines(cart)).toEqual([{ menu_item_id: 1, quantity: 2, note: null }, { menu_item_id: 2, quantity: 1, note: 'Tidak pedas' }]);
  });

  it('mengeluarkan menu yang habis tanpa menghapus pilihan lain', () => {
    expect(Object.keys(withoutSoldOut(cart, [item(1, 10_000, false), item(2, 5_000)]))).toEqual(['2']);
  });
});

describe('tulisan', () => {
  it('menyebut lama dan waktu tunggu dengan singkat', () => {
    expect([0, 59, 60, 75].map(duration)).toEqual(['baru saja', '59 mnt', '1 jam', '1 j 15 mnt']);
    expect(waitText(0)).toBe('Bisa langsung duduk.');
    expect(waitText(25)).toBe('Tunggu sekitar 25 menit.');
    expect(waitText(null)).toMatch(/Hubungi kami/);
  });
});

describe('uuid', () => {
  it('membuat UUID versi 4 yang berbeda-beda', () => {
    const ids = Array.from({ length: 50 }, uuid);
    expect(new Set(ids).size).toBe(50);
    expect(ids.every((id) => /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/.test(id))).toBe(true);
  });
});
