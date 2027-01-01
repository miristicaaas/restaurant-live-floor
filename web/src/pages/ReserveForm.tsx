import { useMutation, useQuery } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router';
import { get, post } from '../api';
import { Field, fieldError, Problem, Stepper } from '../components';
import { clockTime, isoDate } from '../format';
import type { PublicReservation } from '../types';

const DAY = 86_400_000;

export function ReserveForm({ now }: { now: number }) {
  const navigate = useNavigate();
  const [date, setDate] = useState(() => isoDate(now + DAY));
  const [party, setParty] = useState(2);
  const [time, setTime] = useState<string | null>(null);
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const slots = useQuery({
    queryKey: ['slots', date, party],
    queryFn: () => get<{ slots: { starts_at: string; available: boolean }[] }>('public/slots', { date, party_size: party }),
    enabled: date !== '',
  });
  const reserve = useMutation({
    mutationFn: () => post<{ reservation: PublicReservation }>('public/reservations', { name, phone, party_size: party, starts_at: time }),
    onSuccess: ({ reservation }) => navigate(`/reservasi/${reservation.code}`),
    onError: () => void slots.refetch(),
  });
  const submit = (event: FormEvent) => { event.preventDefault(); reserve.mutate(); };
  const list = slots.data?.slots ?? [];

  return (
    <form className="reserve-form" onSubmit={submit}>
      <div className="pair">
        <Field label="Tanggal" error={fieldError(slots.error, 'date')}>
          <input type="date" value={date} min={isoDate(now)} max={isoDate(now + 30 * DAY)} required onChange={(event) => { setDate(event.target.value); setTime(null); }} />
        </Field>
        <div className="field"><span>Jumlah tamu</span><Stepper label="tamu" min={1} max={8} value={party} onChange={(value) => { setParty(value); setTime(null); }} /></div>
      </div>
      <fieldset className="slots">
        <legend>Jam datang</legend>
        {slots.isPending && <p>Mencari jam yang tersedia…</p>}
        {slots.isSuccess && list.length === 0 && <p>Tidak ada jam tersisa pada tanggal ini. Pilih tanggal lain.</p>}
        {list.map((slot) => (
          <label key={slot.starts_at}>
            <input type="radio" name="time" value={slot.starts_at} checked={time === slot.starts_at} disabled={!slot.available} required onChange={() => setTime(slot.starts_at)} />
            <span>{clockTime(slot.starts_at)}</span>
          </label>
        ))}
      </fieldset>
      <div className="pair">
        <Field label="Nama" error={fieldError(reserve.error, 'name')}>
          <input value={name} onChange={(event) => setName(event.target.value)} required minLength={2} maxLength={100} autoComplete="name" />
        </Field>
        <Field label="Nomor telepon" error={fieldError(reserve.error, 'phone')}>
          <input type="tel" value={phone} onChange={(event) => setPhone(event.target.value)} required autoComplete="tel" placeholder="0812 0000 0000" />
        </Field>
      </div>
      <Problem error={reserve.error} />
      <button className="button main" disabled={reserve.isPending}>{reserve.isPending ? 'Memesan…' : 'Pesan meja ini'}</button>
    </form>
  );
}
