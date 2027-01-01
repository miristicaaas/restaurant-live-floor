import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router';
import { get, post } from '../api';
import { Failure, Loading, Problem } from '../components';
import { clockTime, dayName } from '../format';
import type { PublicReservation } from '../types';

const TITLE: Record<PublicReservation['status'], string> = {
  booked: 'Meja Anda sudah dipesan', seated: 'Selamat menikmati', completed: 'Terima kasih sudah datang',
  cancelled: 'Reservasi dibatalkan', no_show: 'Reservasi sudah berakhir',
};

export function ReservationPage() {
  const { code = '' } = useParams();
  const client = useQueryClient();
  const query = useQuery({ queryKey: ['reservation', code], queryFn: () => get<{ reservation: PublicReservation }>(`public/reservations/${code}`) });
  const cancel = useMutation({
    mutationFn: () => post<{ reservation: PublicReservation }>(`public/reservations/${code}/cancel`),
    onSuccess: (data) => client.setQueryData(['reservation', code], data),
  });
  if (query.isPending) return <Loading />;
  if (query.isError) return <Failure error={query.error} retry={() => void query.refetch()} />;
  const { reservation } = query.data;

  return (
    <main className="receipt">
      <h1>{TITLE[reservation.status]}</h1>
      <dl>
        <div><dt>Atas nama</dt><dd>{reservation.name}</dd></div>
        <div><dt>Hari</dt><dd>{dayName(reservation.starts_at)}</dd></div>
        <div><dt>Jam</dt><dd>{clockTime(reservation.starts_at)}</dd></div>
        <div><dt>Meja</dt><dd>{reservation.table}, {reservation.area.toLowerCase()}</dd></div>
        <div><dt>Tamu</dt><dd>{reservation.party_size} orang</dd></div>
        <div><dt>Kode</dt><dd>{reservation.code}</dd></div>
      </dl>
      {reservation.status === 'booked' && <p>Simpan alamat halaman ini. Sebutkan kode di atas saat datang.</p>}
      <Problem error={cancel.error} />
      <div className="actions">
        <Link className="button main" to="/">Ke halaman utama</Link>
        {reservation.status === 'booked' && <button type="button" className="button quiet" disabled={cancel.isPending} onClick={() => cancel.mutate()}>Batalkan reservasi</button>}
      </div>
    </main>
  );
}
