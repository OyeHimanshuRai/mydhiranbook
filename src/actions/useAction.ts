import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { t } from '../i18n';
import { newKey } from '../payments/idempotency';
import { ActionResult, ReleasePreview, RenewPreview } from '../types/loan';

export type ActionBody = Record<string, unknown>;
/** ok: done. rejected: definite 4xx, nothing happened, new key made. ambiguous: outcome unknown, same key and values must be re-sent. conflict: the server already holds this key, never resend. busy: in flight. */
export type ActionOutcome = 'ok' | 'rejected' | 'ambiguous' | 'conflict' | 'busy';
export type ActionPhase = 'idle' | 'ambiguous' | 'conflict';

export const RECORDED_ACTION = 'This action was already sent with this reference. Check the loan before doing it again.';

const isAuthLost = (e: ApiError) => e.status === 401 || e.code === 'session_revoked';
/** The server already holds this key (HTTP 409 / idempotency_conflict). Never resend, never mint a new key. */
const isRecorded = (e: ApiError) => e.status === 409 || e.code === 'idempotency_conflict';
/** A definite rejection: the server looked at the request and said no. A 4xx without the JSON envelope (a proxy page) is NOT definite. */
const isDefinite = (e: ApiError) =>
  e.code === 'validation_failed' || e.code === 'business_rule' ||
  (e.code !== 'request_failed' && e.status >= 400 && e.status < 500 && ![401, 408, 409, 429].includes(e.status));

const toApiError = (e: unknown): ApiError => (e instanceof ApiError ? e : new ApiError('server_error', t('Something went wrong. Try again.'), 0));

/** The loan to show after the action: a renewal opens the NEW loan (also on a replay, where the server answers with the old loan). */
export const loanToOpen = (r: ActionResult): number => r.payment?.renewed_loan_id ?? r.loan.loan.id;

/**
 * One loan-action write (same rules as usePayment). ONE idempotency key lives as long as the sheet is open. After an ambiguous failure
 * (offline, timeout, 5xx) the SAME key and the SAME body are re-sent. A fresh key is made only after a definite 4xx rejection.
 * After a 409 the sheet is terminal.
 */
export function useAction(loanId: string, path: string) {
  const cache = useQueryClient();
  const { signOut } = useAuth();
  const key = useRef('');
  if (!key.current) key.current = newKey();
  const busy = useRef(false);
  const sent = useRef<ActionBody | null>(null);
  const phaseRef = useRef<ActionPhase>('idle');
  const [phase, setPhaseState] = useState<ActionPhase>('idle');
  const [error, setError] = useState<ApiError | null>(null);
  const [result, setResult] = useState<ActionResult | null>(null);

  const setPhase = (p: ActionPhase) => { phaseRef.current = p; setPhaseState(p); };

  const m = useMutation({
    retry: 0,
    mutationFn: (b: ActionBody) => api<ActionResult>(`/loans/${encodeURIComponent(loanId)}/${path}`, { method: 'POST', body: { ...b, idempotency_key: key.current } }),
  });
  const send = m.mutateAsync;

  const refresh = useCallback(() => {
    void cache.invalidateQueries({ queryKey: ['loan', loanId] });
    void cache.invalidateQueries({ queryKey: ['loans'] });
    void cache.invalidateQueries({ queryKey: ['customer'] });
    void cache.invalidateQueries({ queryKey: ['notices'] });
  }, [cache, loanId]);

  const submit = useCallback(async (typed: ActionBody = {}): Promise<ActionOutcome> => {
    if (busy.current) return 'busy';
    if (phaseRef.current === 'conflict') return 'conflict';
    busy.current = true;
    const body = phaseRef.current === 'ambiguous' && sent.current ? sent.current : typed; // unresolved earlier attempt: re-send its exact body
    sent.current = body;
    setError(null);
    try {
      const data = await send(body);
      cache.setQueryData(['loan', String(data.loan.loan.id)], data.loan); // that loan's own state (the new loan after a renewal)
      refresh(); // the old loan after a renewal, the lists, the customer and the notices
      sent.current = null;
      setPhase('idle');
      setResult(data);
      return 'ok';
    } catch (e) {
      const err = toApiError(e);
      if (isAuthLost(err)) void signOut();
      if (isRecorded(err)) {
        setError(new ApiError(err.code, RECORDED_ACTION, err.status, err.field));
        setPhase('conflict');
        refresh();
        return 'conflict';
      }
      setError(err);
      if (isDefinite(err)) { key.current = newKey(); sent.current = null; setPhase('idle'); return 'rejected'; }
      setPhase('ambiguous');
      return 'ambiguous';
    } finally {
      busy.current = false;
    }
  }, [cache, refresh, send, signOut]);

  const clearError = useCallback(() => setError(null), []);
  return { submit, refresh, pending: m.isPending, error, result, phase, clearError };
}

function useAuthLost(err: ApiError | null) {
  const { signOut } = useAuth();
  useEffect(() => { if (err && isAuthLost(err)) void signOut(); }, [err, signOut]);
}

/** What renewing collects, from the server, for the typed terms (debounced). `current` is true only when the answer is for the values on screen. */
export function useRenewPreview(loanId: string, tenure: string, rate: string, valid: boolean) {
  const [debounced, setDebounced] = useState({ tenure, rate });
  useEffect(() => {
    const t = setTimeout(() => setDebounced({ tenure, rate }), 400);
    return () => clearTimeout(t);
  }, [tenure, rate]);
  const current = debounced.tenure === tenure && debounced.rate === rate;
  const q = useQuery({
    queryKey: ['renew-preview', loanId, debounced.tenure, debounced.rate],
    queryFn: () => api<RenewPreview>(`/loans/${encodeURIComponent(loanId)}/renew-preview?tenure_months=${encodeURIComponent(debounced.tenure)}&interest_rate_monthly=${encodeURIComponent(debounced.rate)}`),
    enabled: valid && current,
    gcTime: 0,
    staleTime: 0,
    retry: 0,
  });
  const err = q.error instanceof ApiError ? q.error : null;
  useAuthLost(err);
  return { ...q, err, ready: valid && current && !!q.data && !q.isFetching && !q.isError };
}

/** The least that releases one item, from the server. */
export function useReleasePreview(loanId: string, itemId: number | null) {
  const q = useQuery({
    queryKey: ['release-preview', loanId, itemId],
    queryFn: () => api<ReleasePreview>(`/loans/${encodeURIComponent(loanId)}/release-preview?item_id=${itemId}`),
    enabled: itemId !== null,
    gcTime: 0,
    staleTime: 0,
    retry: 0,
  });
  const err = q.error instanceof ApiError ? q.error : null;
  useAuthLost(err);
  return { ...q, err };
}
