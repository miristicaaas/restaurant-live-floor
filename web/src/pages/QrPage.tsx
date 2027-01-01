import { useQuery } from '@tanstack/react-query';
import { QRCodeSVG } from 'qrcode.react';
import { Link } from 'react-router';
import { get } from '../api';
import { Failure, Loading } from '../components';
import { useSession } from '../session';

type Row = { id: number; code: string; area: string; seats: number; token: string };

export function QrPage() {
  const { app } = useSession();
  const query = useQuery({ queryKey: ['qr-codes'], queryFn: () => get<{ tables: Row[] }>('qr-codes') });
  if (query.isPending) return <Loading />;
  if (query.isError) return <Failure error={query.error} retry={() => void query.refetch()} />;
  return (
    <main className="qr">
      <header>
        <div><h1>Kode QR meja</h1><p>Cetak lalu letakkan di meja. Kode hanya berfungsi selama meja sedang dipakai tamu.</p></div>
        <button type="button" className="button main" onClick={() => window.print()}>Cetak semua</button>
      </header>
      <ul>
        {query.data.tables.map((table) => (
          <li key={table.id}>
            <p>{app.name}</p>
            <QRCodeSVG value={`${location.origin}/meja/${table.token}`} size={168} level="M" title={`Kode QR meja ${table.code}`} />
            <h2>{table.code}</h2>
            <p>Pindai untuk memesan</p>
            <Link to={`/meja/${table.token}`}>Buka menu meja ini</Link>
          </li>
        ))}
      </ul>
    </main>
  );
}
