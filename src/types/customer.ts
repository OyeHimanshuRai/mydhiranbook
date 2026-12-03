import type { Loan } from '../LoanCard';

export type CustomerListItem = {
  id: number;
  name: string;
  customer_code: string | null;
  mobile: string | null;
  has_photo: boolean;
  loan_state: 'evidence' | 'active' | 'none' | 'no_open';
  pending_evidence: number;
  active_loans: number;
  outstanding: number | string;
  outstanding_formatted: string;
};

export type CustomersResponse = {
  customers: CustomerListItem[];
  page: { current: number; last: number; per_page: number; total: number };
};

export type CustomerDetail = {
  id: number;
  name: string;
  customer_code: string | null;
  mobile: string | null;
  address: string | null;
  state_code: string | null;
  notes: string | null;
  has_photo: boolean;
  kyc: {
    has_pan: boolean;
    pan_masked: string | null;
    has_id_number: boolean;
    aadhaar_masked: string | null;
  };
};

export type CustomerSummary = {
  loans_by_status: Record<string, number>;
  total_loans: number;
  active_loans: number;
  outstanding: number | string;
  outstanding_formatted: string;
};

export type CustomerDetailResponse = {
  customer: CustomerDetail;
  summary: CustomerSummary;
  loans: Loan[];
};
