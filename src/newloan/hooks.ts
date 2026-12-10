import { useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { t } from '../i18n';
import { newKey } from '../payments/idempotency';
import { Borrower, CreateResult, DraftField, DraftRead, Preview } from './types';

const asError = (e: unknown) => (e instanceof ApiError ? e : new ApiError('server_error', t('Something went wrong. Try again.'), 0));
const authLost = (e: ApiError) => e.status === 401 || e.code === 'session_revoked';

/** Sign out when the session is gone; every hook here reports through this. */
function useAuthLost() {
  const { signOut } = useAuth();
  return useCallback((e: ApiError) => { if (authLost(e)) void signOut(); }, [signOut]);
}

/** Debounced (350 ms) borrower search, 2+ characters. A late answer to an older query is dropped. */
export function useBorrowerSearch(text: string) {
  const lost = useAuthLost();
  const seq = useRef(0);
  const [rows, setRows] = useState<Borrower[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    const q = text.trim();
    if (q.length < 2) { seq.current++; setRows([]); setBusy(false); setError(null); return; }
    const mine = ++seq.current;
    setBusy(true);
    const t = setTimeout(async () => {
      try {
        const d = await api<{ borrowers: Borrower[] }>(`/borrowers/search?q=${encodeURIComponent(q.slice(0, 100))}`);
        if (seq.current === mine) { setRows(d.borrowers); setError(null); }
      } catch (e) {
        const err = asError(e); lost(err);
        if (seq.current === mine) { setRows([]); setError(err.message); }
      } finally {
        if (seq.current === mine) setBusy(false);
      }
    }, 350);
    return () => { clearTimeout(t); seq.current++; };
  }, [text, lost]);
  return { rows, busy, error };
}

/** The route's customer_id (set when the customer-writes screen returns here): the borrower's name from the customer endpoint. */
export async function fetchBorrower(id: string): Promise<Borrower | null> {
  try {
    const d = await api<{ customer: { id: number; name: string; mobile: string | null; customer_code: string | null; has_photo?: boolean } }>(`/customers/${encodeURIComponent(id)}`);
    return { id: d.customer.id, name: d.customer.name, mobile: d.customer.mobile, code: d.customer.customer_code, has_photo: d.customer.has_photo };
  } catch { return null; }
}

/** The server's live numbers for the form (debounced 400 ms). Only the newest request may answer; the app never works a number out. */
export function useLoanPreview(body: object | null) {
  const lost = useAuthLost();
  const seq = useRef(0);
  const [attempt, setAttempt] = useState(0);
  const [state, setState] = useState<{ data: Preview | null; error: string | null; loading: boolean; json: string | null }>({ data: null, error: null, loading: false, json: null });
  const json = body ? JSON.stringify(body) : null;
  useEffect(() => {
    if (json === null) { seq.current++; setState({ data: null, error: null, loading: false, json }); return; }
    const mine = ++seq.current;
    setState({ data: null, error: null, loading: true, json });
    const t = setTimeout(async () => {
      try {
        const d = await api<Preview>('/loans/preview', { method: 'POST', body: JSON.parse(json) });
        if (seq.current === mine) setState({ data: d, error: null, loading: false, json });
      } catch (e) {
        const err = asError(e); lost(err);
        if (seq.current === mine) setState({ data: null, error: err.code === 'validation_failed' ? 'Check the numbers you typed.' : err.message, loading: false, json });
      }
    }, 400);
    return () => { clearTimeout(t); seq.current++; };
  }, [json, lost, attempt]);
  // Invalidate in this render, before useEffect: a queued Next/Create cannot use approval for older input.
  const current = state.json === json ? state : { data: null, error: null, loading: json !== null };
  return { ...current, retry: () => setAttempt(n => n + 1) };
}

/**
 * Server-side draft of the form (raw typed fields only: the server drops anything else, so never borrower, PAN or ID).
 * On open it reads any saved draft (`found`), saving is debounced (1 s) and best-effort, and a 409 (draft cleared elsewhere) just re-reads
 * a fresh generation instead of retrying.
 */
export function useLoanDraft(fields: DraftField[], active: boolean) {
  const gen = useRef<string | null>(null);
  const [found, setFound] = useState<DraftField[] | null>(null);
  const [ready, setReady] = useState(false);
  const stopped = useRef(false);

  const read = useCallback(async () => {
    try {
      const d = await api<DraftRead>('/drafts/new-loan');
      gen.current = d.generation;
      return d;
    } catch { return null; }
  }, []);

  useEffect(() => {
    let live = true;
    void read().then((d) => {
      if (!live) return;
      if (d?.draft?.fields?.length) setFound(d.draft.fields);
      setReady(true);
    });
    return () => { live = false; };
  }, [read]);

  const json = JSON.stringify(fields);
  useEffect(() => {
    if (!active || !ready || found || stopped.current || !gen.current) return;
    const t = setTimeout(async () => {
      if (stopped.current || !gen.current) return;
      try {
        await api('/drafts/new-loan', { method: 'PUT', body: { generation: gen.current, fields: JSON.parse(json) } });
      } catch (e) {
        if (asError(e).status === 409) await read(); // cleared elsewhere: take the new generation, save again on the next change
      }
    }, 1000);
    return () => clearTimeout(t);
  }, [json, active, ready, found, read]);

  const discard = useCallback(async () => {
    setFound(null);
    if (!gen.current) return;
    try {
      const d = await api<{ generation: string }>('/drafts/new-loan', { method: 'DELETE', body: { generation: gen.current } });
      gen.current = d.generation;
    } catch { await read(); }
  }, [read]);

  /** The loan exists: the server already cleared the draft, so stop saving. */
  const stop = useCallback(() => { stopped.current = true; }, []);
  return { found, accept: () => setFound(null), discard, stop };
}

export type CreatePhase = 'idle' | 'ambiguous' | 'conflict' | 'done';

/** A definite refusal: the server looked and said no, so nothing was created and a fresh key is safe. Everything else (offline, timeout, 5xx, 404...) is unknown. */
const isDefinite = (e: ApiError) =>
  e.code === 'validation_failed'
  || e.code === 'business_rule'
  || (e.code !== 'request_failed' && e.status >= 400 && e.status < 500 && ![401, 408, 409, 429].includes(e.status));

/**
 * One create attempt = one idempotency key. After an unknown outcome the SAME key and the SAME body are re-sent (the form is locked);
 * a fresh key is made only after a definite refusal. A 409 is terminal: the server already holds that key, never retry it.
 */
export function useCreateLoan() {
  const cache = useQueryClient();
  const lost = useAuthLost();
  const key = useRef('');
  const sent = useRef<object | null>(null);
  const busy = useRef(false);
  const [phase, setPhase] = useState<CreatePhase>('idle');
  const phaseRef = useRef<CreatePhase>('idle');
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<ApiError | null>(null);
  const [result, setResult] = useState<CreateResult | null>(null);
  const move = (p: CreatePhase) => { phaseRef.current = p; setPhase(p); };

  const submit = useCallback(async (typed: object): Promise<CreateResult | null> => {
    if (busy.current || phaseRef.current === 'conflict' || phaseRef.current === 'done') return null;
    busy.current = true; setPending(true); setError(null);
    if (!key.current) key.current = newKey();
    const body = phaseRef.current === 'ambiguous' && sent.current ? sent.current : typed; // locked values after an unknown outcome
    sent.current = body;
    try {
      const d = await api<CreateResult>('/loans', { method: 'POST', body: { ...body, idempotency_key: key.current } });
      cache.setQueryData(['loan', String(d.loan.loan.id)], d.loan);
      void cache.invalidateQueries({ queryKey: ['loans'] });
      void cache.invalidateQueries({ queryKey: ['customer'] });
      sent.current = null; move('done'); setResult(d);
      return d;
    } catch (e) {
      const err = asError(e); lost(err); setError(err);
      if (err.status === 409 || err.code === 'idempotency_conflict') { move('conflict'); return null; }
      if (isDefinite(err)) { key.current = ''; sent.current = null; move('idle'); return null; }
      move('ambiguous');
      return null;
    } finally {
      busy.current = false; setPending(false);
    }
  }, [cache, lost]);

  return { submit, phase, pending, error, result };
}
