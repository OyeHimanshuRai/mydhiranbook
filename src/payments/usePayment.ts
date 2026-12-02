import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { t } from '../i18n';
import { newKey } from './idempotency';
import { PayBody, PayOutcome, PayPhase, PaymentKind, InterestPreview, PaymentResult, PreclosePreview } from './types';

const PATH: Record<PaymentKind, string> = { pay_interest: 'pay-interest', repay: 'repay', pre_close: 'pre-close', pay_installment: 'pay-installment' };
export const RECORDED = 'A payment with this reference was already recorded. Check the payment history before sending another one.';

const isAuthLost = (e: ApiError) => e.status === 401 || e.code === 'session_revoked';
/** The server already holds a payment under this key (HTTP 409 / idempotency_conflict). Never resend, never mint a new key. */
const isRecorded = (e: ApiError) => e.status === 409 || e.code === 'idempotency_conflict';
/**
 * A definite rejection: the server looked at the request and said no, so nothing was recorded.
 * A 4xx without the JSON envelope (code 'request_failed', e.g. a proxy page) is NOT definite.
 */
const isDefinite = (e: ApiError) =>
  e.code === 'validation_failed' || e.code === 'business_rule' ||
  (e.code !== 'request_failed' && e.status >= 400 && e.status < 500 && ![401, 408, 409, 429].includes(e.status));

function toApiError(e: unknown): ApiError {
  return e instanceof ApiError ? e : new ApiError('server_error', t('Something went wrong. Try again.'), 0);
}

/**
 * One payment write. ONE idempotency key lives as long as the sheet is open. After an ambiguous failure
 * (offline, timeout, 5xx) the SAME key and the SAME body are re-sent, the typed values cannot change. A fresh key is
 * made only after a definite 4xx rejection. After a 409 the sheet is terminal: the server already recorded this key.
 */
export function usePayment(loanId: string, kind: PaymentKind) {
  const cache = useQueryClient();
  const { signOut } = useAuth();
  const key = useRef('');
  if (!key.current) key.current = newKey();
  const busy = useRef(false);
  const sent = useRef<PayBody | null>(null); // the exact body of the last unresolved attempt
  const phaseRef = useRef<PayPhase>('idle');
  const [phase, setPhaseState] = useState<PayPhase>('idle');
  const [error, setError] = useState<ApiError | null>(null);
  const [result, setResult] = useState<PaymentResult | null>(null);

  const setPhase = (p: PayPhase) => { phaseRef.current = p; setPhaseState(p); };

  const m = useMutation({
    retry: 0,
    mutationFn: (b: PayBody) =>
      api<PaymentResult>(`/loans/${encodeURIComponent(loanId)}/${PATH[kind]}`, { method: 'POST', body: { ...b, idempotency_key: key.current } }),
  });
  const send = m.mutateAsync;

  /** Refetch everything a payment can change; the detail screen below the sheet shows the history. */
  const refresh = useCallback(() => {
    void cache.invalidateQueries({ queryKey: ['loan', loanId] });
    void cache.invalidateQueries({ queryKey: ['loans'] });
    void cache.invalidateQueries({ queryKey: ['customer'] });
  }, [cache, loanId]);

  const submit = useCallback(async (typed: PayBody): Promise<PayOutcome> => {
    if (busy.current) return 'busy';
    if (phaseRef.current === 'conflict') return 'conflict';
    busy.current = true;
    // Unresolved earlier attempt: re-send its exact body whatever the caller passes.
    const body = phaseRef.current === 'ambiguous' && sent.current ? sent.current : typed;
    sent.current = body;
    setError(null);
    try {
      const data = await send(body);
      cache.setQueryData(['loan', loanId], data.loan);
      void cache.invalidateQueries({ queryKey: ['loans'] });
      void cache.invalidateQueries({ queryKey: ['customer'] });
      sent.current = null;
      setPhase('idle');
      setResult(data);
      return 'ok';
    } catch (e) {
      const err = toApiError(e);
      if (isAuthLost(err)) void signOut();
      if (isRecorded(err)) {
        setError(new ApiError(err.code, RECORDED, err.status, err.field));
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
  }, [cache, loanId, refresh, send, signOut]);

  const clearError = useCallback(() => setError(null), []);
  return { submit, refresh, pending: m.isPending, error, result, phase, clearError };
}

/** Pre-close quote, fetched fresh every time the sheet opens. */
export const usePreclosePreview = (loanId: string, enabled: boolean) => useServerQuote<PreclosePreview>('preclose', 'pre-close-preview', loanId, enabled);

/** Interest and penalty due today (accrued up to now, not the nightly-booked figure), fetched fresh every time the sheet opens. */
export const useInterestPreview = (loanId: string, enabled: boolean) => useServerQuote<InterestPreview>('interest-due', 'interest-preview', loanId, enabled);

function useServerQuote<T>(key: string, path: string, loanId: string, enabled: boolean) {
  const { signOut } = useAuth();
  const q = useQuery({
    queryKey: [key, loanId],
    queryFn: () => api<T>(`/loans/${encodeURIComponent(loanId)}/${path}`),
    enabled,
    gcTime: 0,
    staleTime: 0,
    retry: 0,
  });
  const err = q.error instanceof ApiError ? q.error : null;
  useEffect(() => {
    if (err && isAuthLost(err)) void signOut();
  }, [err, signOut]);
  return { ...q, err };
}
