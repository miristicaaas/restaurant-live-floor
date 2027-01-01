import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRef, useState } from 'react';
import { useParams } from 'react-router';
import { get, post } from '../api';
import { useNow } from '../clock';
import { Failure, Loading, Problem, Sheet } from '../components';
import { clockTime, duration, minutesSince, money } from '../format';
import { usePolling } from '../live';
import { cartCount, cartLines, cartTotal, MenuPicker, withoutSoldOut, type Cart } from '../MenuPicker';
import { BillTable, OrderList } from '../OrderList';
import { useSession } from '../session';
import type { GuestTable, MenuItem, Visit } from '../types';
import { uuid } from '../uuid';

/** Dibuka tamu lewat kode QR di meja. */
export default function Guest() {
  const { token = '' } = useParams();
  const { app } = useSession();
  const client = useQueryClient();
  const path = `table/${token}`;
  const query = useQuery({ queryKey: ['guest', token], queryFn: () => get<GuestTable>(path), refetchInterval: usePolling() });
  const [cart, setCart] = useState<Cart>({});
  const [open, setOpen] = useState<'cart' | 'bill' | null>(null);
  // Kunci yang sama dipakai ulang sampai pesanan benar-benar masuk, jadi menekan dua kali tidak memesan dua kali.
  const key = useRef(uuid());
  const save = (data: GuestTable) => client.setQueryData(['guest', token], data);

  const order = useMutation({
    mutationFn: () => post<GuestTable>(`${path}/orders`, { client_key: key.current, items: cartLines(cart) }),
    onSuccess: (data) => { save(data); setCart({}); setOpen(null); key.current = uuid(); },
    onError: async () => { const { data } = await query.refetch(); if (data) setCart((current) => withoutSoldOut(current, data.menu)); },
  });
  const call = useMutation({ mutationFn: () => post<GuestTable>(`${path}/call`), onSuccess: save });
  const bill = useMutation({ mutationFn: () => post<GuestTable>(`${path}/bill`), onSuccess: (data) => { save(data); setOpen('bill'); } });

  if (query.isPending) return <Loading />;
  if (query.isError) return <Failure error={query.error} retry={() => void query.refetch()} />;
  const { table, menu, visit, clock } = query.data;
  const count = cartCount(cart);

  return (
    <div className="guest">
      <header className="guest-head">
        <p>{app.name}</p>
        <h1>Meja {table.code}</h1>
        {visit
          ? <GuestStatus visit={visit} data={query.data} receivedAt={query.dataUpdatedAt} />
          : <p>Anda bisa melihat menu sekarang. Untuk mulai memesan, sampaikan nomor meja ini ke pelayan.</p>}
        {visit && (
          <div className="actions">
            <button type="button" className="button" disabled={call.isPending || !!visit.waiter_called_at} onClick={() => call.mutate()}>
              {visit.waiter_called_at ? 'Pelayan sedang ke sini' : 'Panggil pelayan'}
            </button>
            {visit.bill.subtotal > 0 && (
              <button type="button" className="button" onClick={() => (visit.bill_requested_at ? setOpen('bill') : bill.mutate())} disabled={bill.isPending}>
                {visit.bill_requested_at ? 'Lihat bon' : 'Minta bon'}
              </button>
            )}
          </div>
        )}
        <Problem error={call.error ?? bill.error} />
      </header>
      {visit && visit.orders.length > 0 && (
        <section className="guest-orders"><h2>Pesanan Anda</h2><OrderList orders={visit.orders} /></section>
      )}
      <MenuPicker menu={menu} cart={cart} onChange={setCart} disabled={!visit} />
      {count > 0 && (
        <button type="button" className="cart-bar" onClick={() => setOpen('cart')}>
          <span>{count} pilihan</span><b>{money(cartTotal(cart, menu))}</b><span>Lihat pesanan</span>
        </button>
      )}
      {open === 'cart' && (
        <CartSheet cart={cart} menu={menu} onChange={setCart} onClose={() => setOpen(null)} onSend={() => order.mutate()} sending={order.isPending} error={order.error} />
      )}
      {open === 'bill' && visit && (
        <Sheet title={`Bon meja ${table.code}`} onClose={() => setOpen(null)}>
          <BillTable bill={visit.bill} />
          <p>Diminta pukul {clockTime(visit.bill_requested_at ?? clock.now)}. Pelayan akan datang membawa mesin pembayaran.</p>
        </Sheet>
      )}
    </div>
  );
}

function GuestStatus({ visit, data, receivedAt }: { visit: Visit; data: GuestTable; receivedAt: number }) {
  const now = useNow(data.clock, receivedAt);
  const text = {
    seated: 'Silakan pilih menu di bawah.',
    waiting: `Pesanan Anda sedang disiapkan, ${duration(minutesSince(visit.waiting_since ?? visit.seated_at, now))} sejak dipesan.`,
    eating: 'Selamat menikmati. Anda masih bisa menambah pesanan.',
    bill: 'Bon sudah diminta.',
  }[visit.status];
  return <p role="status">{text}</p>;
}

function CartSheet({ cart, menu, onChange, onClose, onSend, sending, error }: {
  cart: Cart; menu: MenuItem[]; onChange: (cart: Cart) => void; onClose: () => void; onSend: () => void; sending: boolean; error: Error | null;
}) {
  const chosen = menu.filter((item) => (cart[item.id]?.quantity ?? 0) > 0);
  return (
    <Sheet title="Periksa pesanan" onClose={onClose}>
      <ul className="cart">
        {chosen.map((item) => (
          <li key={item.id}>
            <b>{cart[item.id]!.quantity}</b><span>{item.name}</span><span>{money(item.price * cart[item.id]!.quantity)}</span>
            <input aria-label={`Catatan untuk ${item.name}`} placeholder="Catatan, misalnya tidak pedas" maxLength={120} value={cart[item.id]!.note}
              onChange={(event) => onChange({ ...cart, [item.id]: { ...cart[item.id]!, note: event.target.value } })} />
          </li>
        ))}
      </ul>
      <Problem error={error} />
      <button type="button" className="button main" disabled={sending || chosen.length === 0} onClick={onSend}>
        {sending ? 'Mengirim…' : `Kirim ke dapur, ${money(cartTotal(cart, menu))}`}
      </button>
    </Sheet>
  );
}
