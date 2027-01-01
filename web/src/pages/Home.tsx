import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Link } from 'react-router';
import { get } from '../api';
import opening from '../assets/pembuka.webp';
import { useNow } from '../clock';
import { Failure, Loading } from '../components';
import { CATEGORY, CROWD, clockTime, localHour, money, waitText } from '../format';
import { useIsLive, usePolling } from '../live';
import { Plan } from '../Plan';
import { useSession } from '../session';
import type { Category, MenuItem, PublicStatus } from '../types';
import { ReserveForm } from './ReserveForm';

const PARTY_SIZES = ['2', '4', '6', '8'];

export function Home() {
  const { app } = useSession();
  const polling = usePolling();
  const status = useQuery({ queryKey: ['status'], queryFn: () => get<PublicStatus>('public/status'), refetchInterval: polling });
  const menu = useQuery({ queryKey: ['menu'], queryFn: () => get<{ menu: MenuItem[] }>('public/menu') });

  if (status.isPending) return <Loading />;
  if (status.isError) return <Failure error={status.error} retry={() => void status.refetch()} />;

  return (
    <div className="home">
      <header className="home-bar">
        <Link to="/" className="brand">{app.name}</Link>
        <nav aria-label="Bagian halaman">
          <a href="#denah">Denah</a><a href="#menu">Menu</a><a href="#reservasi">Reservasi</a><Link to="/staf">Staf</Link>
        </nav>
      </header>
      <main>
        <Hero status={status.data} receivedAt={status.dataUpdatedAt} />
        <LiveFloor status={status.data} receivedAt={status.dataUpdatedAt} />
        {menu.data && <Menu items={menu.data.menu} />}
        <section id="reservasi" className="reserve">
          <div>
            <h2>Reservasi meja</h2>
            <p>Meja disimpan 20 menit dari jam yang Anda pilih. Tidak perlu akun dan tidak ada biaya.</p>
          </div>
          <ReserveForm now={Date.parse(status.data.clock.now)} />
        </section>
      </main>
      <footer className="home-foot">
        <p>{app.name} adalah restoran fiktif untuk memperagakan aplikasi ini. Buka setiap hari, {status.data.open.replace(':', '.')} sampai {status.data.close.replace(':', '.')}.</p>
      </footer>
    </div>
  );
}

type StatusProps = { status: PublicStatus; receivedAt: number };

function Hero({ status, receivedAt }: StatusProps) {
  const [party, setParty] = useState('2');
  const isLive = useIsLive();
  const now = useNow(status.clock, receivedAt);
  const { crowd } = status;
  return (
    <section className="hero">
      <div className="hero-text">
        <p className="hero-clock">{isLive && <i aria-hidden="true" />}Pukul {clockTime(now)}{status.clock.simulated && ' (jam simulasi)'}</p>
        <h1>{CROWD[crowd.level]}</h1>
        {crowd.level === 'closed'
          ? <p className="hero-answer">Kami buka lagi pukul {status.open.replace(':', '.')}.</p>
          : (
            <>
              <fieldset className="party">
                <legend>Datang berapa orang?</legend>
                {PARTY_SIZES.map((size) => (
                  <label key={size}>
                    <input type="radio" name="party" value={size} checked={party === size} onChange={() => setParty(size)} />
                    <span>{size}</span>
                  </label>
                ))}
              </fieldset>
              <p className="hero-answer" aria-live="polite">{waitText(crowd.waits[party])}</p>
            </>
          )}
        <a className="button main" href="#reservasi">Reservasi meja</a>
      </div>
      <img className="hero-photo" src={opening} alt="Sepiring pappardelle jamur dengan daun sage" width="1228" height="899" />
    </section>
  );
}

function LiveFloor({ status, receivedAt }: StatusProps) {
  const now = useNow(status.clock, receivedAt);
  const { crowd } = status;
  return (
    <section id="denah" className="live-floor">
      <div className="live-head">
        <h2>{crowd.tables_occupied} dari {crowd.tables} meja terisi</h2>
        <ul className="legend" aria-label="Keterangan warna">
          <li className="tone-taken">Terisi</li><li className="tone-open">Kosong</li>
        </ul>
      </div>
      <Plan
        label="Denah meja saat ini"
        tables={status.tables.map((table) => ({
          shape: table,
          tone: table.occupied ? 'taken' : 'open',
          guests: table.occupied ? table.seats : 0,
          label: `Meja ${table.code}, ${table.seats} kursi, ${table.occupied ? 'terisi' : 'kosong'}`,
        }))}
      />
      <BusyHours status={status} hour={localHour(now)} />
    </section>
  );
}

function BusyHours({ status, hour }: { status: PublicStatus; hour: number }) {
  const most = Math.max(1, ...status.busy_hours.map((item) => item.guests));
  const quietest = status.busy_hours.filter((item) => item.hour > hour).sort((a, b) => a.guests - b.guests)[0];
  return (
    <div className="hours">
      <div>
        <h3>Jam ramai hari ini</h3>
        <p>Rata-rata jumlah tamu pada hari yang sama selama empat minggu terakhir.{quietest && ` Setelah ini, paling lengang sekitar pukul ${quietest.hour}.00.`}</p>
      </div>
      <ol>
        {status.busy_hours.map((item) => (
          <li key={item.hour} className={item.hour === hour ? 'is-now' : undefined} title={`Pukul ${item.hour}.00: ${item.guests} tamu`}>
            <b>{item.guests}</b>
            <i style={{ height: `${(item.guests / most) * 100}%` }} />
            <span>{item.hour}</span>
          </li>
        ))}
      </ol>
    </div>
  );
}

function Menu({ items }: { items: MenuItem[] }) {
  const categories = Object.keys(CATEGORY) as Category[];
  return (
    <section id="menu" className="menu">
      <h2>Menu</h2>
      {categories.map((category) => (
        <div key={category} className="menu-group">
          <h3>{CATEGORY[category]}</h3>
          <ul>
            {items.filter((item) => item.category === category).map((item) => (
              <li key={item.id} className={item.is_available ? undefined : 'is-out'}>
                <img src={item.photo} alt="" width="800" height="600" loading="lazy" />
                <div><strong>{item.name}</strong><span>{item.is_available ? money(item.price) : 'Habis hari ini'}</span></div>
                <p>{item.description}</p>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </section>
  );
}
