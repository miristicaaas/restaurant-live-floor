import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Link } from 'react-router';
import { post } from '../api';
import { Field, Problem } from '../components';
import { useSession } from '../session';
import { setSession } from '../sessionCache';
import type { User } from '../types';

const DEMO = [['manajer', 'Manajer', 'Semua layar dan simulasi'], ['pelayan', 'Pelayan', 'Denah, reservasi, kode QR'], ['dapur', 'Dapur', 'Pesanan masuk dan menu habis']] as const;

export function Login() {
  const { app } = useSession();
  const client = useQueryClient();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const login = useMutation({
    mutationFn: (data: { email: string; password: string }) => post<{ user: User }>('login', data),
    onSuccess: ({ user }) => setSession(client, user),
  });
  const submit = (event: FormEvent) => { event.preventDefault(); login.mutate({ email, password }); };

  return (
    <main className="login">
      <Link to="/" className="brand">{app.name}</Link>
      <h1>Masuk untuk staf</h1>
      {app.demo && (
        <section className="demo" aria-label="Akun contoh">
          <p>Ini versi peragaan. Pilih peran untuk langsung masuk:</p>
          {DEMO.map(([name, label, detail]) => (
            <button key={name} type="button" disabled={login.isPending} onClick={() => login.mutate({ email: `${name}@contoh.test`, password: 'Demo-12345' })}>
              <b>{label}</b><span>{detail}</span>
            </button>
          ))}
        </section>
      )}
      <form onSubmit={submit}>
        <Field label="Email"><input type="email" value={email} onChange={(event) => setEmail(event.target.value)} required autoComplete="username" /></Field>
        <Field label="Kata sandi"><input type="password" value={password} onChange={(event) => setPassword(event.target.value)} required autoComplete="current-password" /></Field>
        <Problem error={login.error} />
        <button className="button main" disabled={login.isPending}>{login.isPending ? 'Memeriksa…' : 'Masuk'}</button>
      </form>
    </main>
  );
}
