import { useMutation, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { get, post } from '../api';
import { Problem, Stepper } from '../components';
import type { Suggestion } from '../types';

export function NewParty({ onDone, onClose }: { onDone: (tableId: number) => void; onClose: () => void }) {
  const [party, setParty] = useState(2);
  const options = useQuery({ queryKey: ['suggestions', party], queryFn: () => get<{ options: Suggestion[] }>('suggestions', { party_size: party }) });
  const seat = useMutation({
    mutationFn: (option: Suggestion) => post('visits', { table_ids: option.table_ids, party_size: party }),
    onSuccess: (_, option) => onDone(option.table_ids[0]!),
    onError: () => void options.refetch(),
  });
  return (
    <>
      <header><h2>Tamu baru</h2><button type="button" className="button quiet" onClick={onClose}>Tutup</button></header>
      <div className="field"><span>Jumlah tamu</span><Stepper label="tamu" min={1} max={16} value={party} onChange={setParty} /></div>
      <h3>Meja yang disarankan</h3>
      {options.data?.options.length === 0 && <p>Belum ada meja kosong yang cukup, atau semuanya segera dipakai reservasi.</p>}
      <ul className="options">
        {options.data?.options.map((option, index) => (
          <li key={option.codes.join()}>
            <button type="button" disabled={seat.isPending} className={index === 0 ? 'is-best' : undefined} onClick={() => seat.mutate(option)}>
              <b>{option.codes.join(' + ')}</b>
              <span>{option.seats} kursi{option.spare === 0 ? ', pas' : `, sisa ${option.spare}`}</span>
              <em>Dudukkan</em>
            </button>
          </li>
        ))}
      </ul>
      <Problem error={seat.error} />
    </>
  );
}
