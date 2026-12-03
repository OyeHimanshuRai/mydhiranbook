// Shapes of the More-menu endpoints (data of the MobileApi envelope). Money arrives as *_formatted text; the app never does money arithmetic.
import { Loan } from '../LoanCard';

export type PageInfo = { current: number; last: number; per_page: number; total: number };

export type Referral = { code: string; link: string; approved: number; referred: { name: string; status: string; date: string | null }[] };
export type Access = {
  plan: string | null; state: 'active' | 'ending' | 'grace' | 'ended' | null; state_label: string | null;
  from: string | null; until: string | null; access_until: string | null; days_left: number | null;
  contact: { email: string | null; phone: string | null };
};
export type DeviceSession = { id: number; device_name: string | null; platform: string; app_version: string | null; last_seen_at: string | null; current: boolean };

export type OldLoan = Loan & { evidence_ok: boolean };
export type OldLoansResponse = { loans: OldLoan[]; page: PageInfo };

export type ReportKey = 'active' | 'overdue' | 'interest' | 'forfeiture' | 'cashbook' | 'profitability';
export type ReportInfo = { key: ReportKey; label: string };

export type LoanReportRow = Loan;
export type InterestRow = {
  id: number; date: string | null; direction: string | null; loan_number: string | null; customer: string | null; mobile: string | null; customer_id?: number | null; has_photo?: boolean;
  amount_formatted: string; interest_formatted: string; penalty_formatted: string; principal_formatted: string;
};
export type CashRow = {
  id: number; date: string | null; type: 'in' | 'out'; loan_number: string | null; source: string; method_label: string; description: string | null;
  amount_formatted: string; balance_formatted: string;
};
export type ReportPage = {
  report: ReportKey; label: string; from: string | null; to: string | null;
  rows: (LoanReportRow | InterestRow | CashRow)[];
  totals: Record<string, string | number>;
  page: PageInfo;
};

export type NoticeToggle = { key: string; label: string; on: boolean };
export type NotificationSettings = { popup: boolean; days: number[]; forfeit_days: number; toggles: NoticeToggle[] };
export type LoanSettings = {
  interest_rate_monthly: string; interest_type: 'flat' | 'daily' | 'compound'; penalty_rate_monthly: string; min_interest_months: number;
  ltv_ratio: string; high_value_threshold: string; high_value_ltv_ratio: string; min_loan_amount: string; max_loan_amount: string;
  processing_fee_type: 'flat' | 'percent'; processing_fee_value: string; tenure_months: number; min_lock_months: number; grace_period_days: number;
  forfeiture_notice_days: number; loan_number_prefix: string | null; loan_number_digits: number;
  advance_interest_enabled: boolean; advance_interest_default_months: number;
};
export type ReceiptField = { key: string; label: string; on: boolean };
export type ReceiptDocument = { key: string; label: string; groups: { label: string; fields: ReceiptField[] }[] };
export type ReceiptSettings = {
  header_text: string | null; footer_text: string | null; terms_text: string | null; closure_text: string | null;
  customer_photo: boolean; item_photos: boolean; hidden_fields: number; documents: ReceiptDocument[];
};
export type SettingsData = {
  loan: LoanSettings;
  receipt: ReceiptSettings;
  notifications: NotificationSettings;
};
