// Shape of GET /api/mobile/v1/loans/{id} (data). Money comes as *_formatted strings; the app never does arithmetic on it.
type N = number | string;
type Money<K extends string> = { [P in K]: N } & { [P in `${K}_formatted`]: string };

export type LoanDetail = {
  loan: {
    id: number;
    number: string;
    status: string;
    status_label: string;
    loan_date: string | null;
    maturity_date: string | null;
    interest_counted_to: string | null;
    tenure_months: number | null;
    interest_rate_monthly: N | null;
    interest_type: string | null;
    interest_type_label: string | null;
    ltv_percent: N | null;
    brought_forward: boolean | N | string | null;
    notes: string | null;
    gold_rate_at_pledge: N | null;
    gold_rate_at_pledge_formatted: string | null;
  };
  customer: { id: number; name: string; mobile: string | null; has_photo?: boolean } | null;
  money: Money<'principal'> & Money<'outstanding_principal'> & Money<'outstanding_interest'> & Money<'outstanding_penalty'> & Money<'total_outstanding'>;
  items: LoanItem[];
  payments: LoanPayment[];
  evidence: { item_photo: boolean; id_proof: boolean; ok: boolean };
  installment: null | { due_date: string | null; days: number; late: boolean; collectable: boolean; amount: N; amount_formatted: string };
  actions: string[];
  /** action key -> why it is off right now (the server's wording). */
  disabled_actions?: Record<string, string>;
  terms?: { interest: string; penalty: string };
  activity: null | { when: string; who: string | null; category: string | null; summary: string }[];
};

export type LoanItem = {
  id: number;
  description: string;
  metal: string | null;
  gross_weight: N | null;
  net_weight: N | null;
  fine_weight: N | null;
  purity: N | null;
  purity_label: string | null;
  status: string;
  status_label: string;
  huid: string | null;
  market_value: N | null;
  market_value_formatted: string | null;
  loan_value: N | null;
  loan_value_formatted: string | null;
};

export type LoanPayment = {
  id: number;
  date: string | null;
  type: string;
  type_label: string;
  method: string | null;
  method_label: string | null;
  amount: N;
  amount_formatted: string;
  principal: N;
  principal_formatted: string;
  interest: N;
  interest_formatted: string;
  penalty: N;
  penalty_formatted: string;
};

/** Human labels for the server-allowed action keys. */
export const ACTION_LABELS: Record<string, string> = {
  pay_interest: 'Pay interest', repay: 'Repay principal', renew: 'Renew', release_item: 'Release item', pre_close: 'Pre-close',
  pay_installment: 'Collect installment', cancel: 'Cancel loan', activate: 'Activate', send_notice: 'Send notice', forfeit: 'Forfeit',
};

/** Action keys that open a sheet (src/actions). Payment keys open the payment sheet. */
export const CONFIRM_ACTIONS = ['cancel', 'activate', 'send_notice', 'forfeit'] as const;
export type ConfirmAction = (typeof CONFIRM_ACTIONS)[number];
export const isConfirmAction = (k: string): k is ConfirmAction => (CONFIRM_ACTIONS as readonly string[]).includes(k);
/** Red buttons: they cannot be undone. */
export const isDestructiveAction = (k: string) => k === 'cancel' || k === 'forfeit' || k === 'pre_close';

/** Success data of release-item / renew / cancel / activate / send-notice / forfeit. After a renew, `loan` is the NEW loan (on a replay it is the old one: open `payment.renewed_loan_id`). */
export type ActionResult = {
  replayed: boolean;
  payment: { id?: number | null; type_label?: string | null; amount_formatted?: string; date?: string | null; renewed_loan_id?: number } | null;
  renewed_from_id?: number;
  loan: LoanDetail;
};

/** GET /loans/{id}/renew-preview (data): what renewing collects right now, from the server. */
export type RenewPreview = {
  allowed: boolean;
  collect_now: string; collect_now_formatted: string;
  renewal_due: string; renewal_due_formatted: string;
  advance_amount: string; advance_amount_formatted: string;
  advance_months: number;
};

/** GET /loans/{id}/release-preview?item_id= (data): the least that releases this item (null when it cannot be worked out). */
export type ReleasePreview = { minimum: string | null; minimum_formatted: string | null };
