import { LoanDetail } from '../types/loan';

export type Metal = 'gold' | 'silver' | 'other';
export type InterestType = '' | 'flat' | 'daily' | 'compound'; // '' = not filled yet (the shop's default arrives with the options)
export type ValueMode = 'metal' | 'appraised';

/** GET /new-loan/options: what the web New Loan page is built from. */
export type Options = {
  purity: Record<'gold' | 'silver', { value: string; label: string }[]>;
  defaults: { interest_rate_monthly: string; interest_type: InterestType; tenure_months: string; penalty_rate_monthly: string; grace_period_days: string };
  advance: { enabled: boolean; default_months: number };
};

/** A photo already shrunk to 1600 px JPEG, ready for upload. */
export type Photo = { uri: string; name: string; type: 'image/jpeg' };

export type Borrower = { id: number; name: string; mobile: string | null; code: string | null; has_photo?: boolean };

/** One pledged item as typed. Everything is text: the server does every calculation. */
export type ItemForm = {
  key: string;
  description: string;
  metal: Metal;
  huid: string;
  pick: string; // the purity dropdown: a preset value, or 'other'
  purity: string; // karat for gold, fineness for silver
  mode: ValueMode;
  gross: string;
  stone: string;
  rate: string; // rate per gram
  value: string; // appraised value
  photos: Photo[]; // up to MAX_PHOTOS, local only: uploaded after the loan exists
};

export const MAX_PHOTOS = 3;

export type TermsForm = {
  principal: string; rate: string; penalty: string; tenure: string; interestType: InterestType;
  advance: string; // months taken now; '' = not filled yet, '0' = switched off
  goldRate: string; silverRate: string; notes: string;
};

/** The borrower's papers, as on the web's KYC section. Local only: uploaded after the loan exists, never drafted. */
export type DocKey = 'id_proof_front' | 'id_proof_back' | 'pan_card';
export type Docs = Partial<Record<DocKey, Photo>>;

export const MAX_ITEMS = 20;
export const emptyTerms: TermsForm = { principal: '', rate: '', penalty: '', tenure: '', interestType: '', advance: '', goldRate: '', silverRate: '', notes: '' };

/** Rates must survive the database's two-decimal storage unchanged. Blank keeps the shop default. */
export function rateError(value: string): string | null {
  const v = value.trim();
  if (v === '' || (/^(?:\d+|\d*\.\d{1,2})$/.test(v) && Number(v) >= 0 && Number(v) <= 10)) return null;
  return 'Enter a rate from 0 to 10 with at most 2 decimal places.';
}

/** The web's rule: only what is still empty takes the shop's setting. */
export function withDefaults(t: TermsForm, o: Options): TermsForm {
  return {
    ...t,
    rate: t.rate || o.defaults.interest_rate_monthly, penalty: t.penalty || o.defaults.penalty_rate_monthly,
    tenure: t.tenure || o.defaults.tenure_months, interestType: t.interestType || o.defaults.interest_type,
    advance: !o.advance.enabled ? '0' : t.advance || String(o.advance.default_months),
  };
}

/** A new metal gets the web's default purity (gold 22K, silver 925); other pieces are always appraised. */
export const metalDefaults = (metal: Metal): Pick<ItemForm, 'metal' | 'pick' | 'purity' | 'mode'> => {
  const purity = metal === 'gold' ? '22' : metal === 'silver' ? '925' : '';
  return { metal, pick: purity, purity, mode: metal === 'other' ? 'appraised' : 'metal' };
};

export const isAppraised = (i: ItemForm) => i.metal === 'other' || i.mode === 'appraised';

let counter = 0;
export const emptyItem = (rate = ''): ItemForm => ({ key: `i${Date.now().toString(36)}${counter++}`, description: '', huid: '', ...metalDefaults('gold'), gross: '', stone: '', rate, value: '', photos: [] });

/** The web's "Gold rate today": fills gold items whose rate is empty or still the previous one; a rate typed on an item stays. */
export const applyGoldRate = (items: ItemForm[], next: string, previous: string) =>
  items.map((i) => (i.metal === 'gold' && (!i.rate || i.rate === previous) ? { ...i, rate: next } : i));

/** What /loans/preview and POST /loans take for one item. Empty fields are left out so the server's own rules speak. */
export function itemBody(i: ItemForm) {
  const out: Record<string, string> = { description: i.description.trim(), metal_type: i.metal };
  if (i.huid.trim()) out.huid = i.huid.trim();
  if (i.gross.trim()) out.gross_weight = i.gross.trim();
  if (i.stone.trim()) out.stone_weight = i.stone.trim();
  if (i.metal !== 'other') {
    out.value_mode = i.mode;
    if (i.purity.trim()) out.purity = i.purity.trim();
  }
  if (isAppraised(i)) {
    if (i.value.trim()) out.market_value = i.value.trim();
  } else if (i.rate.trim()) out.rate_per_gram_at_pledge = i.rate.trim();
  return out;
}

/** The loan-level rate when "today's rate" is left empty: the rate on the first item of that metal (a choice, not a calculation). */
function firstRate(items: ItemForm[], metal: Metal) {
  return items.find((i) => i.metal === metal && !isAppraised(i) && i.rate.trim())?.rate.trim();
}

export function previewBody(items: ItemForm[], t: TermsForm) {
  const b: Record<string, unknown> = { items: items.map(itemBody), advance_interest_months: Number(t.advance) || 0 };
  if (t.principal.trim()) b.principal_amount = t.principal.trim();
  if (t.rate.trim()) b.interest_rate_monthly = t.rate.trim();
  if (t.tenure.trim()) b.tenure_months = t.tenure.trim();
  return b;
}

export function createBody(borrower: Borrower, items: ItemForm[], t: TermsForm) {
  const b: Record<string, unknown> = { ...previewBody(items, t), customer_id: borrower.id };
  if (t.interestType) b.interest_type = t.interestType;
  if (t.penalty.trim()) b.penalty_rate_monthly = t.penalty.trim();
  if (t.notes.trim()) b.notes = t.notes.trim();
  const gold = t.goldRate.trim() || firstRate(items, 'gold');
  const silver = t.silverRate.trim() || firstRate(items, 'silver');
  if (gold) b.gold_rate_on_date = gold;
  if (silver) b.silver_rate_on_date = silver;
  return b;
}

/**
 * Presence checks only, to enable the Next button: the server decides what is valid. `goldRateLater`: on the Items step a gold rate may still
 * be empty, because "Gold rate today" on the Terms step fills it (as on the web's single page).
 */
export const itemReady = (i: ItemForm, goldRateLater = false) =>
  !!i.description.trim() && (isAppraised(i) ? !!i.value.trim() : !!(i.gross.trim() && i.purity.trim() && (i.rate.trim() || (goldRateLater && i.metal === 'gold'))));

/** POST /loans/preview (data), exactly as the server sends it, plus its rupee text. */
export type Preview = {
  items: { purity_note: string; stone_too_heavy: boolean; net_metal_weight: number; fine_weight: number; market_value_formatted: string; loan_value_formatted: string }[];
  formatted: Record<'totalMarketValue' | 'totalLoanValue' | 'maxPrincipal' | 'monthlyInterest' | 'processingFee' | 'advanceInterest' | 'cashToHandOver' | 'limitDifference' | 'principal', string>;
  advanceInterest: number;
  principalHint: string;
  principalProblem: boolean;
  overLimit: boolean;
  limitRatio: number;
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
    { n: 'principal_amount', v: t.principal }, { n: 'interest_rate_monthly', v: t.rate }, { n: 'penalty_rate_monthly', v: t.penalty },
    { n: 'tenure_months', v: t.tenure }, { n: 'interest_type', v: t.interestType }, { n: 'advance_interest_months', v: t.advance },
    { n: 'gold_rate_on_date', v: t.goldRate }, { n: 'silver_rate_on_date', v: t.silverRate }, { n: 'notes', v: t.notes },
  ];
  items.forEach((i, n) => {
    f.push({ n: `items[${n}][description]`, v: i.description }, { n: `items[${n}][huid]`, v: i.huid }, { n: `items[${n}][metal_type]`, v: i.metal },
      { n: `#it-purity-${n}`, v: i.pick }, { n: `#it-purity-custom-${n}`, v: i.pick === 'other' ? i.purity : '' }, { n: `items[${n}][value_mode]`, v: i.mode },
      { n: `items[${n}][gross_weight]`, v: i.gross }, { n: `items[${n}][stone_weight]`, v: i.stone },
      { n: `items[${n}][rate_per_gram_at_pledge]`, v: i.rate }, { n: `items[${n}][market_value]`, v: i.value });
  });
  return f;
}

const METALS: Metal[] = ['gold', 'silver', 'other'];
const TYPES: InterestType[] = ['flat', 'daily', 'compound'];

export function fromDraft(fields: DraftField[]): { items: ItemForm[]; terms: TermsForm } {
  const get = (n: string) => fields.find((f) => f.n === n)?.v ?? '';
  const terms: TermsForm = {
    ...emptyTerms, principal: get('principal_amount'), rate: get('interest_rate_monthly'), penalty: get('penalty_rate_monthly'), tenure: get('tenure_months'),
    interestType: TYPES.find((x) => x === get('interest_type')) ?? '', advance: ['0', '1', '2', '3'].includes(get('advance_interest_months')) ? get('advance_interest_months') : '',
    goldRate: get('gold_rate_on_date'), silverRate: get('silver_rate_on_date'), notes: get('notes'),
  };
  const items: ItemForm[] = [];
  for (let n = 0; n < MAX_ITEMS; n++) {
    if (!fields.some((f) => f.n === `items[${n}][description]`)) break;
    const metal = METALS.find((m) => m === get(`items[${n}][metal_type]`)) ?? 'gold';
    const d = metalDefaults(metal);
    const pick = metal === 'other' ? '' : get(`#it-purity-${n}`) || d.pick;
    items.push({ ...emptyItem(), ...d, description: get(`items[${n}][description]`), huid: get(`items[${n}][huid]`), pick,
      purity: pick === 'other' ? get(`#it-purity-custom-${n}`) : pick, mode: metal === 'other' || get(`items[${n}][value_mode]`) === 'appraised' ? 'appraised' : 'metal',
      gross: get(`items[${n}][gross_weight]`), stone: get(`items[${n}][stone_weight]`), rate: get(`items[${n}][rate_per_gram_at_pledge]`), value: get(`items[${n}][market_value]`) });
  }
  return { items, terms };
}

/** Anything worth restoring? Pre-filled defaults do not count: only what a person types. */
export const draftHasContent = (f: DraftField[]) => f.some((x) => x.v.trim() !== '' && /principal_amount|_rate_on_date|notes|\[(description|huid|gross_weight|stone_weight|rate_per_gram_at_pledge|market_value)\]/.test(x.n));
