import { LoanDetail } from '../types/loan';

export type PaymentKind = 'pay_interest' | 'repay' | 'pre_close' | 'pay_installment';
export type PaymentMethod = 'cash' | 'upi' | 'card' | 'bank_transfer';

export const PAYMENT_KINDS: readonly PaymentKind[] = ['pay_interest', 'repay', 'pre_close', 'pay_installment'];

/** Kinds with no typed amount: the server decides it (pre-close quote, installment). */
export const isFixedAmount = (k: PaymentKind) => k === 'pre_close' || k === 'pay_installment';
export const isPaymentKind = (k: string): k is PaymentKind => (PAYMENT_KINDS as readonly string[]).includes(k);

export const METHODS: { key: PaymentMethod; label: string }[] = [
  { key: 'cash', label: 'Cash' },
  { key: 'upi', label: 'UPI' },
  { key: 'card', label: 'Card' },
  { key: 'bank_transfer', label: 'Bank transfer' },
];

/** Body of a payment POST, without the idempotency key (the hook adds it). */
export type PayBody = { amount?: number; payment_method: PaymentMethod };

/** Success data of pay-interest / repay / pre-close / pay-installment. */
export type PaymentResult = {
  replayed: boolean;
  payment: { id: number; type_label: string; amount_formatted: string; date: string | null } | null;
  loan: LoanDetail;
};

/** GET /loans/{id}/interest-preview (data). */
export type InterestPreview = {
  allowed: boolean;
  through_date: string;
  interest_due: string;
  interest_due_formatted: string;
  penalty_due: string;
  penalty_due_formatted: string;
};

/** GET /loans/{id}/pre-close-preview (data). */
export type PreclosePreview = {
  collect: string;
  collect_formatted: string;
  through_date: string;
  allowed: boolean;
  reason: string | null;
  unused_advance_formatted?: string;
  unused_advance_note?: string | null;
};

/**
 * ok: recorded. rejected: definite 4xx, nothing recorded, new key made. ambiguous: outcome unknown, same key and same
 * values must be re-sent or the loan checked. conflict: the server already recorded this key, never resend. busy: a request is in flight.
 */
export type PayOutcome = 'ok' | 'rejected' | 'ambiguous' | 'conflict' | 'busy';
export type PayPhase = 'idle' | 'ambiguous' | 'conflict';
