import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useCallback, useRef, useState } from 'react';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { t } from '../i18n';
import { newKey } from '../payments/idempotency';

export type OldLoanResult = { replayed: boolean; warning?: string | null; loan: { loan: { id: number; number: string } } };
export type SubmitPhase = 'idle' | 'ambiguous' | 'conflict';

export const RECORDED = 'This old loan may already be saved. Open Old loans and check before adding it again.';

const isDefinite = (e: ApiError) =>
  e.code === 'validation_failed' || e.code === 'business_rule' ||
  (e.code !== 'request_failed' && e.status >= 400 && e.status < 500 && ![401, 404, 408, 409, 429].includes(e.status));

/**
 * One Old loan write. ONE idempotency key lives as long as the form is open (the form is remounted for "add another").
 * After an ambiguous failure (offline, timeout, 5xx) the SAME key and the SAME body are sent again and the typed values are locked.
 * A fresh key is made only after a definite 4xx rejection. After a 409 (or a 404 on a retry, which means the server already has the key)
 * the form is terminal: it never sends again.
 */
export function useOldLoanSubmit() {
  const cache = useQueryClient();
  const { signOut } = useAuth();
  const key = useRef('');
  if (!key.current) key.current = newKey();
  const busy = useRef(false);
  const sent = useRef<Record<string, unknown> | null>(null);
  const phaseRef = useRef<SubmitPhase>('idle');
  const [phase, setPhaseState] = useState<SubmitPhase>('idle');
  const [error, setError] = useState<ApiError | null>(null);
  const [result, setResult] = useState<OldLoanResult | null>(null);
  const setPhase = (p: SubmitPhase) => { phaseRef.current = p; setPhaseState(p); };

  const m = useMutation({
    retry: 0,
    mutationFn: (body: Record<string, unknown>) => api<OldLoanResult>('/old-loans', { method: 'POST', body: { ...body, idempotency_key: key.current } }),
  });
  const send = m.mutateAsync;

  const refresh = useCallback(() => {
    void cache.invalidateQueries({ queryKey: ['old-loans'] });
    void cache.invalidateQueries({ queryKey: ['loans'] });
    void cache.invalidateQueries({ queryKey: ['customers'] });
    void cache.invalidateQueries({ queryKey: ['notices'] });
  }, [cache]);

  const submit = useCallback(async (typed: Record<string, unknown>) => {
    if (busy.current || phaseRef.current === 'conflict') return;
    busy.current = true;
    const body = phaseRef.current === 'ambiguous' && sent.current ? sent.current : typed; // an unresolved attempt is re-sent exactly as it was
    sent.current = body;
    setError(null);
    try {
      const data = await send(body);
      sent.current = null;
      setPhase('idle');
      refresh();
      setResult(data);
    } catch (e) {
      const err = e instanceof ApiError ? e : new ApiError('server_error', t('Something went wrong. Try again.'), 0);
      if (err.status === 401 || err.code === 'session_revoked') void signOut();
      if (err.status === 409 || err.code === 'idempotency_conflict' || (err.status === 404 && phaseRef.current === 'ambiguous')) {
        setError(new ApiError(err.code, RECORDED, err.status, err.field));
        setPhase('conflict');
        refresh();
      } else if (isDefinite(err)) {
        key.current = newKey(); sent.current = null; setPhase('idle'); setError(err);
      } else {
        setPhase('ambiguous'); setError(err);
      }
    } finally {
      busy.current = false;
    }
  }, [refresh, send, signOut]);

  return { submit, pending: m.isPending, error, result, phase };
}
