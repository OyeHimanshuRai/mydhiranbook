import { PaymentMethod } from '../payments/types';
import { LoanDetail } from '../types/loan';

export type Metal = 'gold' | 'silver' | 'other';
export type InterestType = '' | 'flat' | 'daily' | 'compound'; // '' = the shop's default (the server fills it in)

/** A photo already shrunk to 1600 px JPEG, ready for upload. */
export type Photo = { uri: string; name: string; type: 'image/jpeg' };

export type Borrower = { id: number; name: string; mobile: string | null; code: string | null; has_photo?: boolean };

/** One pledged item as typed. Everything is text: the server does every calculation. */
export type ItemForm = {
  key: string;
  description: string;
  metal: Metal;
  purity: string; // karat for gold, fineness for silver
  gross: string;
  stone: string;
  rate: string; // rate per gram
  value: string; // appraised value, "other" only
  photos: Photo[]; // up to MAX_PHOTOS, local only: uploaded after the loan exists
};

export const MAX_PHOTOS = 3;

export type TermsForm = { principal: string; rate: string; tenure: string; interestType: InterestType; advance: string; method: PaymentMethod };

export const MAX_ITEMS = 20;
export const emptyTerms: TermsForm = { principal: '', rate: '', tenure: '', interestType: '', advance: '0', method: 'cash' };

let counter = 0;
export const emptyItem = (): ItemForm => ({ key: `i${Date.now().toString(36)}${counter++}`, description: '', metal: 'gold', purity: '', gross: '', stone: '', rate: '', value: '', photos: [] });

/** What /loans/preview and POST /loans take for one item. Empty fields are left out so the server's own rules speak. */
export function itemBody(i: ItemForm) {
  const out: Record<string, string> = { description: i.description.trim(), metal_type: i.metal };
  if (i.gross.trim()) out.gross_weight = i.gross.trim();
  if (i.stone.trim()) out.stone_weight = i.stone.trim();
  if (i.metal === 'other') {
    if (i.value.trim()) out.market_value = i.value.trim();
  } else {
    if (i.purity.trim()) out.purity = i.purity.trim();
    if (i.rate.trim()) out.rate_per_gram_at_pledge = i.rate.trim();
  }
  return out;
}

/** The loan-level metal rates are the rate typed on the first item of that metal (a choice, not a calculation). */
function firstRate(items: ItemForm[], metal: Metal) {
  return items.find((i) => i.metal === metal && i.rate.trim())?.rate.trim();
}

export function previewBody(items: ItemForm[], t: TermsForm) {
  const b: Record<string, unknown> = { items: items.map(itemBody), advance_interest_months: Number(t.advance) || 0 };
  if (t.principal.trim()) b.principal_amount = t.principal.trim();
  if (t.rate.trim()) b.interest_rate_monthly = t.rate.trim();
  if (t.tenure.trim()) b.tenure_months = t.tenure.trim();
  return b;
}

export function createBody(borrower: Borrower, items: ItemForm[], t: TermsForm) {
  const b: Record<string, unknown> = { ...previewBody(items, t), customer_id: borrower.id, payment_method: t.method };
  if (t.interestType) b.interest_type = t.interestType;
  const gold = firstRate(items, 'gold');
  const silver = firstRate(items, 'silver');
  if (gold) b.gold_rate_on_date = gold;
  if (silver) b.silver_rate_on_date = silver;
  return b;
}

/** Presence checks only, to enable the Next button: the server decides what is valid. */
export const itemReady = (i: ItemForm) => !!i.description.trim() && (i.metal === 'other' ? !!i.value.trim() : !!(i.gross.trim() && i.purity.trim() && i.rate.trim()));

/** POST /loans/preview (data), exactly as the server sends it, plus its rupee text. */
export type Preview = {
  items: { purity_note: string; stone_too_heavy: boolean; market_value_formatted: string; loan_value_formatted: string }[];
  formatted: Record<'totalMarketValue' | 'totalLoanValue' | 'maxPrincipal' | 'monthlyInterest' | 'processingFee' | 'advanceInterest' | 'cashToHandOver' | 'limitDifference', string>;
  principalHint: string;
  principalProblem: boolean;
  overLimit: boolean;
  limitLabel: string;
  advanceDays: number;
  nextInstallmentLabel: string;
  itemsDone: boolean;
  termsDone: boolean;
};

export type CreateResult = { replayed: boolean; loan: LoanDetail };

/** GET/PUT/DELETE /drafts/new-loan. */
export type DraftField = { n: string; v: string };
export type DraftRead = { generation: string; draft: { savedAt: number; fields: DraftField[] } | null };

/** Draft field names are the web form's, because the server keeps only those. Never the borrower: identity is never drafted. */
export function toDraft(items: ItemForm[], t: TermsForm): DraftField[] {
  const f: DraftField[] = [
    { n: 'principal_amount', v: t.principal }, { n: 'interest_rate_monthly', v: t.rate }, { n: 'tenure_months', v: t.tenure },
    { n: 'interest_type', v: t.interestType }, { n: 'advance_interest_months', v: t.advance },
  ];
  items.forEach((i, n) => {
    f.push({ n: `items[${n}][description]`, v: i.description }, { n: `items[${n}][metal_type]`, v: i.metal }, { n: `#it-purity-${n}`, v: i.purity },
      { n: `items[${n}][gross_weight]`, v: i.gross }, { n: `items[${n}][stone_weight]`, v: i.stone },
      { n: `items[${n}][rate_per_gram_at_pledge]`, v: i.rate }, { n: `items[${n}][market_value]`, v: i.value });
  });
  return f;
}

const METALS: Metal[] = ['gold', 'silver', 'other'];
const TYPES: InterestType[] = ['', 'flat', 'daily', 'compound'];

export function fromDraft(fields: DraftField[]): { items: ItemForm[]; terms: TermsForm } {
  const get = (n: string) => fields.find((f) => f.n === n)?.v ?? '';
  const terms: TermsForm = {
    ...emptyTerms, principal: get('principal_amount'), rate: get('interest_rate_monthly'), tenure: get('tenure_months'),
    interestType: TYPES.find((x) => x === get('interest_type')) ?? '', advance: ['0', '1', '2', '3'].includes(get('advance_interest_months')) ? get('advance_interest_months') : '0',
  };
  const items: ItemForm[] = [];
  for (let n = 0; n < MAX_ITEMS; n++) {
    if (!fields.some((f) => f.n === `items[${n}][description]`)) break;
    const metal = METALS.find((m) => m === get(`items[${n}][metal_type]`)) ?? 'gold';
    items.push({ ...emptyItem(), description: get(`items[${n}][description]`), metal, purity: get(`#it-purity-${n}`), gross: get(`items[${n}][gross_weight]`),
      stone: get(`items[${n}][stone_weight]`), rate: get(`items[${n}][rate_per_gram_at_pledge]`), value: get(`items[${n}][market_value]`) });
  }
  return { items, terms };
}

/** Anything worth restoring? An untouched form is not. */
export const draftHasContent = (f: DraftField[]) => f.some((x) => x.v.trim() !== '' && !['metal_type', 'advance_interest_months'].some((k) => x.n.includes(k)));
