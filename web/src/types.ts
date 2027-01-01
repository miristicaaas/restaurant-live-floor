export type Role = 'manager' | 'floor' | 'kitchen';
export type User = { id: number; name: string; email: string; role: Role };
export type AppInfo = { name: string; timezone: string; demo: boolean; realtime_key: string | null };
export type Session = { user: User | null; app: AppInfo };

export type Clock = { now: string; speed: number; simulated: boolean; running: boolean };
export type TableShape = {
  id: number; code: string; area: string; seats: number;
  shape: 'round' | 'square'; x: number; y: number; width: number; height: number;
};

export type CrowdLevel = 'closed' | 'quiet' | 'moderate' | 'busy' | 'full';
export type Crowd = {
  level: CrowdLevel; guests: number; seats: number; tables: number; tables_occupied: number;
  waits: Record<string, number | null>;
};
export type PublicStatus = {
  clock: Clock; open: string; close: string; crowd: Crowd;
  busy_hours: { hour: number; guests: number }[];
  tables: (TableShape & { occupied: boolean })[];
};

export type Category = 'starter' | 'main' | 'dessert' | 'drink';
export type MenuItem = {
  id: number; name: string; category: Category; description: string; price: number;
  prep_minutes: number; photo: string; is_available: boolean;
};

export type ItemStatus = 'queued' | 'cooking' | 'ready' | 'served' | 'cancelled';
export type OrderItem = {
  id: number; menu_item_id: number; name: string; price: number; quantity: number;
  note: string | null; status: ItemStatus; started_at: string | null; ready_at: string | null;
};
export type Order = { id: number; source: 'guest' | 'staff'; placed_at: string; items: OrderItem[] };
export type Bill = { subtotal: number; service: number; tax: number; total: number };

export type VisitStatus = 'seated' | 'waiting' | 'eating' | 'bill';
export type TableStatus = VisitStatus | 'free' | 'reserved' | 'dirty';
export type Visit = {
  id: number; status: VisitStatus; table_ids: number[]; table_codes: string[]; seats: number; party_size: number;
  seated_at: string; waiting_since: string | null; waiter_called_at: string | null; bill_requested_at: string | null;
  bill: Bill; orders: Order[];
};

export type Reservation = {
  id: number; code: string; name: string; phone: string; party_size: number; dining_table_id: number;
  status: 'booked' | 'seated' | 'completed' | 'cancelled' | 'no_show'; starts_at: string; ends_at: string;
};
export type FloorTable = TableShape & {
  status: TableStatus; dirty_since: string | null; visit_id: number | null; next_reservation: Reservation | null;
};
export type Floor = {
  clock: Clock; crowd: Crowd; rules: { late_minutes: number; long_stay_minutes: number };
  tables: FloorTable[]; visits: Visit[];
};
export type Kitchen = {
  clock: Clock; rules: { late_minutes: number };
  orders: (Order & { table_codes: string[] })[]; menu: MenuItem[];
};
export type GuestTable = { clock: Clock; table: { code: string; area: string }; menu: MenuItem[]; visit: Visit | null };
export type Suggestion = { table_ids: number[]; codes: string[]; seats: number; spare: number };
export type PublicReservation = {
  code: string; name: string; party_size: number; status: Reservation['status']; starts_at: string; table: string; area: string;
};
