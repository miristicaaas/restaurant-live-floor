import { useEffect, useRef, type ReactNode } from 'react';
import { ApiError } from './api';

export const Loading = () => <p className="state" role="status">Memuat…</p>;

export function Failure({ error, retry }: { error: Error; retry: () => void }) {
  return (
    <div className="state" role="alert">
      <p>{error.message}</p>
      <button type="button" className="button" onClick={retry}>Coba lagi</button>
    </div>
  );
}

/** Pesan gagal di dekat tombol yang ditekan. */
export function Problem({ error }: { error: Error | null }) {
  return error ? <p className="problem" role="alert">{error.message}</p> : null;
}

export function fieldError(error: Error | null, field: string): string | undefined {
  return error instanceof ApiError ? error.errors[field]?.[0] : undefined;
}

export function Field({ label, error, children }: { label: string; error?: string | undefined; children: ReactNode }) {
  return (
    <label className="field">
      <span>{label}</span>
      {children}
      {error && <small role="alert">{error}</small>}
    </label>
  );
}

export function Stepper({ value, onChange, min = 0, max = 20, label }: {
  value: number; onChange: (value: number) => void; min?: number; max?: number; label: string;
}) {
  return (
    <div className="stepper" role="group" aria-label={label}>
      <button type="button" onClick={() => onChange(value - 1)} disabled={value <= min} aria-label={`Kurangi ${label}`}>−</button>
      <output aria-live="polite">{value}</output>
      <button type="button" onClick={() => onChange(value + 1)} disabled={value >= max} aria-label={`Tambah ${label}`}>+</button>
    </div>
  );
}

export function Sheet({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const dialog = ref.current;
    dialog?.showModal();
    return () => dialog?.close();
  }, []);
  return (
    <dialog ref={ref} className="sheet" aria-label={title} onCancel={(event) => { event.preventDefault(); onClose(); }}
      onClick={(event) => { if (event.target === ref.current) onClose(); }}>
      <div className="sheet-body">
        <header><h2>{title}</h2><button type="button" className="button quiet" onClick={onClose}>Tutup</button></header>
        {children}
      </div>
    </dialog>
  );
}
