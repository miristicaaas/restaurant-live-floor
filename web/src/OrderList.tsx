import { ITEM_STATUS, money } from './format';
import type { Bill, Order } from './types';

export function BillTable({ bill }: { bill: Bill }) {
  return (
    <dl className="bill">
      <div><dt>Pesanan</dt><dd>{money(bill.subtotal)}</dd></div>
      <div><dt>Layanan 5%</dt><dd>{money(bill.service)}</dd></div>
      <div><dt>Pajak 10%</dt><dd>{money(bill.tax)}</dd></div>
      <div className="total"><dt>Total</dt><dd>{money(bill.total)}</dd></div>
    </dl>
  );
}

export function OrderList({ orders, onServe }: { orders: Order[]; onServe?: (itemId: number) => void }) {
  return (
    <ul className="order-list">
      {orders.flatMap((order) => order.items).filter((item) => item.status !== 'cancelled').map((item) => (
        <li key={item.id} className={`is-${item.status}`}>
          <b>{item.quantity}</b>
          <span>{item.name}{item.note && <em>{item.note}</em>}</span>
          {item.status === 'ready' && onServe
            ? <button type="button" className="button small" onClick={() => onServe(item.id)}>Antar</button>
            : <small>{ITEM_STATUS[item.status]}</small>}
        </li>
      ))}
    </ul>
  );
}
