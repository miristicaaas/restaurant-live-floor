import { Stepper } from './components';
import { CATEGORY, money } from './format';
import type { Category, MenuItem } from './types';

export type Cart = Record<number, { quantity: number; note: string }>;
export const cartCount = (cart: Cart) => Object.values(cart).reduce((sum, line) => sum + line.quantity, 0);
export const cartTotal = (cart: Cart, menu: MenuItem[]) => menu.reduce((sum, item) => sum + item.price * (cart[item.id]?.quantity ?? 0), 0);
export const cartLines = (cart: Cart) =>
  Object.entries(cart).filter(([, line]) => line.quantity > 0).map(([id, line]) => ({ menu_item_id: Number(id), quantity: line.quantity, note: line.note.trim() || null }));
/** Menu yang habis sejak dimasukkan ke keranjang ikut dikeluarkan, supaya pesanan lain tetap bisa dikirim. */
export const withoutSoldOut = (cart: Cart, menu: MenuItem[]): Cart =>
  Object.fromEntries(Object.entries(cart).filter(([id]) => menu.find((item) => item.id === Number(id))?.is_available));

export function MenuPicker({ menu, cart, onChange, disabled = false }: { menu: MenuItem[]; cart: Cart; onChange: (cart: Cart) => void; disabled?: boolean }) {
  const set = (id: number, quantity: number) => onChange({ ...cart, [id]: { note: '', ...cart[id], quantity } });
  return (
    <div className="picker">
      {(Object.keys(CATEGORY) as Category[]).map((category) => (
        <section key={category}>
          <h3>{CATEGORY[category]}</h3>
          <ul>
            {menu.filter((item) => item.category === category).map((item) => {
              const quantity = cart[item.id]?.quantity ?? 0;
              return (
                <li key={item.id} className={item.is_available ? undefined : 'is-out'}>
                  <img src={item.photo} alt="" width="800" height="600" loading="lazy" />
                  <div>
                    <strong>{item.name}</strong>
                    <p>{item.description}</p>
                    <span>{money(item.price)}</span>
                  </div>
                  {!item.is_available ? <small>Habis</small>
                    : quantity > 0 ? <Stepper label={item.name} value={quantity} max={20} onChange={(value) => set(item.id, value)} />
                      : <button type="button" className="button small" disabled={disabled} onClick={() => set(item.id, 1)} aria-label={`Tambah ${item.name}`}>Tambah</button>}
                </li>
              );
            })}
          </ul>
        </section>
      ))}
    </div>
  );
}
