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
  customer: { id: number; name: string; mobile: string | null } | null;
  money: Money<'principal'> & Money<'outstanding_principal'> & Money<'outstanding_interest'> & Money<'outstanding_penalty'> & Money<'total_outstanding'>;
  items: LoanItem[];
  payments: LoanPayment[];
  evidence: { item_photo: boolean; id_proof: boolean; ok: boolean };
  installment: null | { due_date: string | null; days: number; late: boolean; collectable: boolean; amount: N; amount_formatted: string };
  actions: string[];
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
