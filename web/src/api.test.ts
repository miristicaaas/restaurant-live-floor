import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiError, get, post } from './api';

const reply = (status: number, body: unknown) => new Response(JSON.stringify(body), { status });
afterEach(() => vi.unstubAllGlobals());

describe('api', () => {
  it('membuang parameter kosong dari alamat', async () => {
    const fetch = vi.fn().mockResolvedValue(reply(200, { data: [] }));
    vi.stubGlobal('fetch', fetch);
    await get('public/slots', { date: '', search: 'kopi & teh', party_size: 2, type: undefined });
    expect(fetch.mock.calls[0]![0]).toBe('/api/public/slots?search=kopi+%26+teh&party_size=2');
  });

  it('mengirim token CSRF dan mengulang sekali saat token kedaluwarsa', async () => {
    document.cookie = 'XSRF-TOKEN=abc%3D';
    const fetch = vi.fn().mockResolvedValueOnce(reply(419, {})).mockResolvedValueOnce(reply(200, { user: null })).mockResolvedValueOnce(reply(201, { ok: true }));
    vi.stubGlobal('fetch', fetch);
    await expect(post('orders', {})).resolves.toEqual({ ok: true });
    expect(fetch).toHaveBeenCalledTimes(3);
    expect(fetch.mock.calls[2]![1].headers['X-XSRF-TOKEN']).toBe('abc=');
  });

  it('meneruskan pesan aturan bisnis beserta rinciannya', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(reply(409, { message: 'Udon udang baru saja habis.', details: [{ menu_item_id: 7 }] })));
    await expect(post('table/abc/orders')).rejects.toMatchObject({ status: 409, message: 'Udon udang baru saja habis.', details: [{ menu_item_id: 7 }] });
  });

  it('tidak menampilkan pesan teknis dari server', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(reply(500, { message: 'SQLSTATE[42P01]' })));
    const error = await get('orders').catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).message).not.toContain('SQLSTATE');
  });
});
