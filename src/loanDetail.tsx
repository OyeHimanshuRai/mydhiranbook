import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { ReactNode } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { BtnContent } from './BtnContent';
import { CustomerAvatar } from './CustomerCard';
import { useT } from './i18n';
import { formatDate } from './LoanCard';
import { isPaymentKind } from './payments/types';
import { color, font, radius, space, touch } from './theme';
import { ACTION_LABELS, isConfirmAction, isDestructiveAction, LoanDetail, LoanItem, LoanPayment } from './types/loan';

/** A titled section. Every screen section is one of these so spacing, title and edge look the same. */
export function Card({ title, aside, children }: { title: string; aside?: ReactNode; children: ReactNode }) {
  const t = useT();
  return (
    <View style={s.card}>
      <View style={s.cardHead}>
        <Text style={s.cardTitle} accessibilityRole="header" maxFontSizeMultiplier={1.3}>{t(title)}</Text>
        {aside}
      </View>
      {children}
    </View>
  );
}

/** A label and a value on one line, value on the right. Used by the new-loan wizard review. */
export function Row({ label, value, bold }: { label: string; value: string | null | undefined; bold?: boolean }) {
  const t = useT();
  if (value === null || value === undefined || value === '') return null;
  return (
    <View style={s.row} accessible accessibilityLabel={`${t(label)}: ${value}`}>
      <Text style={s.rowLabel}>{t(label)}</Text>
      <Text style={[s.rowValue, bold && s.bold]}>{value}</Text>
    </View>
  );
}

/** Label above value, in a fixed-width cell: `cols` cells per line, so values line up in columns instead of floating. */
export function Cell({ label, value, cols, bold, tone }: { label: string; value: string | null | undefined; cols: 2 | 3; bold?: boolean; tone?: string }) {
  const t = useT();
  if (value === null || value === undefined || value === '') return null;
  return (
    <View style={[s.cell, { width: cols === 2 ? '50%' : '33.333%' }]} accessible accessibilityLabel={`${t(label)}: ${value}`}>
      <Text style={s.cellLabel} numberOfLines={1} maxFontSizeMultiplier={1.3}>{t(label)}</Text>
      <Text style={[s.cellValue, bold && s.bold, tone ? { color: tone } : null]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} maxFontSizeMultiplier={1.3}>{value}</Text>
    </View>
  );
}

const Grid = ({ children }: { children: ReactNode }) => <View style={s.grid}>{children}</View>;

/** A white strip of equal columns with dividers: label over value. Empty values are dropped. */
function Strip({ cells, small }: { cells: [string, string | null | undefined][]; small?: boolean }) {
  const t = useT();
  const shown = cells.filter(([, v]) => v !== null && v !== undefined && v !== '');
  if (shown.length === 0) return null;
  return (
    <View style={s.weights}>
      {shown.map(([label, v], i) => (
        <View key={label} style={[s.weight, i > 0 && s.weightSep]} accessible accessibilityLabel={`${t(label)}: ${v}`}>
          <Text style={s.cellLabel} numberOfLines={2} maxFontSizeMultiplier={1.3}>{t(label)}</Text>
          <Text style={[s.weightValue, small && s.weightSmall]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} maxFontSizeMultiplier={1.3}>{v}</Text>
        </View>
      ))}
    </View>
  );
}

/** A tinted tile with one big figure: label on top, value, and a small line under it. */
function Stat({ label, value, sub, tone }: { label: string; value: string | null | undefined; sub?: string; tone?: string }) {
  const t = useT();
  if (value === null || value === undefined || value === '') return null;
  return (
    <View style={s.stat} accessible accessibilityLabel={`${t(label)}: ${value}${sub ? ` ${sub}` : ''}`}>
      <Text style={s.cellLabel} numberOfLines={1} maxFontSizeMultiplier={1.3}>{t(label)}</Text>
      <Text style={[s.statValue, tone ? { color: tone } : null]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.7} maxFontSizeMultiplier={1.3}>{value}</Text>
      {sub ? <Text style={s.muted} numberOfLines={1}>{sub}</Text> : null}
    </View>
  );
}

const show = (v: number | string | null | undefined, unit = '') => (v === null || v === undefined || v === '' ? null : `${v}${unit}`);

/** Top of the screen: who it is, what is owed, and how the amount splits. */
export function SummaryCard({ money, customer, onOpen }: { money: LoanDetail['money']; customer: LoanDetail['customer']; onOpen: () => void }) {
  const t = useT();
  return (
    <View style={s.hero}>
      {customer ? (
        <View style={s.who}>
          <Pressable style={({ pressed }) => [s.whoMain, pressed && s.pressed]} onPress={onOpen} accessibilityRole="button" accessibilityLabel={t('Open customer {name}', { name: customer.name })}>
            <CustomerAvatar id={customer.id} name={customer.name} hasPhoto={customer.has_photo} size={44} />
            <View style={{ flex: 1 }}>
              <Text style={s.whoName} numberOfLines={1} maxFontSizeMultiplier={1.3}>{customer.name}</Text>
              {customer.mobile ? <Text style={s.whoSub} numberOfLines={1}>{customer.mobile}</Text> : null}
            </View>
            <Ionicons name="chevron-forward" size={20} color={color.soft} />
          </Pressable>
          {customer.mobile ? (
            <Pressable
              style={({ pressed }) => [s.call, pressed && s.pressed]}
              onPress={() => void Linking.openURL(`tel:${customer.mobile}`).catch(() => undefined)}
              accessibilityRole="button"
              accessibilityLabel={t('Call {name} on {mobile}', { name: customer.name, mobile: customer.mobile })}
            >
              <Ionicons name="call" size={20} color={color.onCloth} />
            </Pressable>
          ) : null}
        </View>
      ) : null}
      <View style={s.heroLine} />
      <Text style={s.bigLabel}>{t('Total outstanding')}</Text>
      <Text style={s.big} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.7} maxFontSizeMultiplier={1.3} accessibilityLabel={`${t('Total outstanding')} ${money.total_outstanding_formatted}`}>{money.total_outstanding_formatted}</Text>
      <Grid>
        <Cell cols={2} label="Principal" value={money.principal_formatted} />
        <Cell cols={2} label="Outstanding principal" value={money.outstanding_principal_formatted} />
        <Cell cols={2} label="Interest" value={money.outstanding_interest_formatted} />
        <Cell cols={2} label="Penalty" value={money.outstanding_penalty_formatted} tone={Number(money.outstanding_penalty) > 0 ? color.danger : undefined} />
      </Grid>
    </View>
  );
}

export function TermsCard({ loan, terms }: { loan: LoanDetail['loan']; terms?: LoanDetail['terms'] }) {
  const t = useT();
  return (
    <Card title="Terms">
      <View style={s.pair}>
        <Stat label="Interest" value={loan.interest_rate_monthly === null ? null : `${loan.interest_rate_monthly}%`} sub={`${t('per month')}${loan.interest_type_label ? ` · ${loan.interest_type_label}` : ''}`} />
        <Stat label="Tenure" value={loan.tenure_months === null ? null : String(loan.tenure_months)} sub={loan.tenure_months === 1 ? t('month') : t('months')} />
      </View>
      <Strip cells={[['Loan date', formatDate(loan.loan_date)], ['Maturity', formatDate(loan.maturity_date)], ['Interest counted to', formatDate(loan.interest_counted_to)]]} />
      <View style={s.chipsRow}>
        {loan.ltv_percent !== null && loan.ltv_percent !== '' ? <Text style={s.fact} maxFontSizeMultiplier={1.3}>{`${t('LTV')}  ${loan.ltv_percent}%`}</Text> : null}
        {loan.gold_rate_at_pledge_formatted ? <Text style={s.fact} maxFontSizeMultiplier={1.3}>{`${t('Gold rate at pledge')}  ${loan.gold_rate_at_pledge_formatted}`}</Text> : null}
      </View>
      {terms ? <Text style={s.note}>{terms.interest}</Text> : null}
      {terms ? <Text style={s.note}>{terms.penalty}</Text> : null}
      {loan.brought_forward ? <Text style={s.note}>{t('Brought forward from an earlier record.')}</Text> : null}
      {loan.notes ? <Text style={s.note}>{loan.notes}</Text> : null}
    </Card>
  );
}

/** One pledged item as a tile: who it is on top, the two values as the headline, weights in a tinted strip, HUID last. */
function ItemBlock({ item, n }: { item: LoanItem; n: number }) {
  const t = useT();
  const kind = [item.metal, item.purity_label ?? show(item.purity)].filter(Boolean).join(' · ');
  const weights: [string, string | null][] = [['Gross weight', show(item.gross_weight, ' g')], ['Net weight', show(item.net_weight, ' g')], ['Fine weight', show(item.fine_weight, ' g')]];
  return (
    <View style={s.tile}>
      <View style={s.itemTop}>
        <View style={s.num}><Text style={s.numText}>{n}</Text></View>
        <View style={{ flex: 1 }}>
          <Text style={s.blockTitle} numberOfLines={2} maxFontSizeMultiplier={1.3}>{item.description}</Text>
          {kind ? <Text style={s.muted} numberOfLines={1}>{kind}</Text> : null}
        </View>
        <Text style={s.tag} maxFontSizeMultiplier={1.3}>{item.status_label}</Text>
      </View>
      <View style={s.values}>
        <View style={s.valueMain} accessible accessibilityLabel={`${t('Loan value')}: ${item.loan_value_formatted ?? '-'}`}>
          <Text style={s.cellLabel}>{t('Loan value')}</Text>
          <Text style={s.valueBig} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} maxFontSizeMultiplier={1.3}>{item.loan_value_formatted ?? '-'}</Text>
        </View>
        <View style={s.valueSide} accessible accessibilityLabel={`${t('Market value')}: ${item.market_value_formatted ?? '-'}`}>
          <Text style={s.cellLabel}>{t('Market value')}</Text>
          <Text style={s.valueSmall} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} maxFontSizeMultiplier={1.3}>{item.market_value_formatted ?? '-'}</Text>
        </View>
      </View>
      <View style={s.weights}>
        {weights.map(([label, v], i) => (
          <View key={label} style={[s.weight, i > 0 && s.weightSep]} accessible accessibilityLabel={`${t(label)}: ${v ?? '-'}`}>
            <Text style={s.cellLabel} numberOfLines={1} maxFontSizeMultiplier={1.3}>{t(label)}</Text>
            <Text style={s.weightValue} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} maxFontSizeMultiplier={1.3}>{v ?? '-'}</Text>
          </View>
        ))}
      </View>
      {item.huid ? <Text style={s.huid} maxFontSizeMultiplier={1.3} accessibilityLabel={`HUID ${item.huid}`}>HUID  {item.huid}</Text> : null}
    </View>
  );
}

export function ItemsCard({ items }: { items: LoanItem[] }) {
  const t = useT();
  return (
    <Card title="Pledged items" aside={items.length > 1 ? <Text style={s.muted}>{t('{n} items', { n: items.length })}</Text> : null}>
      {items.length === 0 ? <Text style={s.muted}>{t('No items recorded.')}</Text> : items.map((i, n) => <ItemBlock key={i.id} item={i} n={n + 1} />)}
    </Card>
  );
}

/** One line that says what is due next, with a Late pill when it is. */
export function InstallmentCard({ inst }: { inst: NonNullable<LoanDetail['installment']> }) {
  const t = useT();
  const due = formatDate(inst.due_date);
  return (
    <Card title="Next installment" aside={inst.late ? <Text style={s.late} maxFontSizeMultiplier={1.3}>{t('Late')}</Text> : null}>
      <View style={[s.pair, inst.late && s.pairLate]}>
        <Stat label="Amount" value={inst.amount_formatted} sub={due ? `${t('Due')} ${due}` : undefined} tone={inst.late ? color.danger : color.cloth} />
        <Stat label={inst.late ? 'Days late' : 'Days left'} value={String(Math.abs(inst.days))} sub={Math.abs(inst.days) === 1 ? t('day') : t('days')} tone={inst.late ? color.danger : undefined} />
      </View>
      {inst.collectable ? null : <Text style={s.muted}>{t('Not collectable yet.')}</Text>}
    </Card>
  );
}

/** A ledger line: date and type on the left, amount on the right, the split under it. */
function PaymentRow({ p, first }: { p: LoanPayment; first: boolean }) {
  const t = useT();
  const meta = [formatDate(p.date), p.method_label].filter(Boolean).join(' · ');
  return (
    <View style={s.tile} accessible accessibilityLabel={`${p.type_label}, ${meta}, ${p.amount_formatted}. ${t('Principal')} ${p.principal_formatted}, ${t('Interest')} ${p.interest_formatted}, ${t('Penalty')} ${p.penalty_formatted}`}>
      <View style={s.payTop}>
        <View style={s.payIcon}><Ionicons name={p.type === 'disbursement' ? 'arrow-up' : 'arrow-down'} size={18} color={p.type === 'disbursement' ? color.cloth : color.ok} /></View>
        <View style={{ flex: 1 }}>
          <Text style={s.blockTitle} numberOfLines={1}>{p.type_label}</Text>
          {meta ? <Text style={s.muted} numberOfLines={1}>{meta}</Text> : null}
        </View>
        <Text style={[s.payAmount, { color: p.type === 'disbursement' ? color.ink : color.ok }]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} maxFontSizeMultiplier={1.3}>{p.amount_formatted}</Text>
      </View>
      <Strip cells={[['Principal', p.principal_formatted], ['Interest', p.interest_formatted], ['Penalty', p.penalty_formatted]]} small />
    </View>
  );
}

export function PaymentsCard({ payments }: { payments: LoanPayment[] }) {
  const t = useT();
  return (
    <Card title="Payments">
      {payments.length === 0 ? <Text style={s.muted}>{t('No payments yet.')}</Text> : payments.map((p, n) => <PaymentRow key={p.id} p={p} first={n === 0} />)}
    </Card>
  );
}

function Check({ ok, label }: { ok: boolean; label: string }) {
  const t = useT();
  return (
    <View style={[s.check, { backgroundColor: ok ? color.okBg : color.dangerBg }]} accessible accessibilityLabel={`${t(label)}: ${ok ? t('done') : t('missing')}`}>
      <Ionicons name={ok ? 'checkmark-circle' : 'close-circle'} size={20} color={ok ? color.ok : color.danger} />
      <Text style={[s.checkText, { color: ok ? color.ok : color.danger }]} maxFontSizeMultiplier={1.3}>{t(label)}</Text>
    </View>
  );
}

export function EvidenceCard({ evidence }: { evidence: LoanDetail['evidence'] }) {
  return (
    <Card title="Evidence">
      <View style={s.checks}>
        <Check ok={evidence.item_photo} label="Item photo" />
        <Check ok={evidence.id_proof} label="ID proof" />
      </View>
    </Card>
  );
}

export function ActivityCard({ activity, loanId }: { activity: NonNullable<LoanDetail['activity']>; loanId?: number }) {
  const t = useT();
  const router = useRouter();
  return (
    <Card title="Activity">
      {activity.length === 0 ? <Text style={s.muted}>{t('No activity yet.')}</Text> : activity.slice(0, 10).map((a, i) => ( // ponytail: latest 10 only; full log stays on the website
        <View key={`${a.when}-${i}`} style={s.logRow}>
          <View style={s.rail}>
            <View style={s.dot} />
            {i < Math.min(activity.length, 10) - 1 ? <View style={s.railLine} /> : null}
          </View>
          <View style={s.logBody}>
            <Text style={s.logText}>{a.summary}</Text>
            <Text style={s.muted}>{[formatDate(a.when) ?? a.when, a.who].filter(Boolean).join(' · ')}</Text>
          </View>
        </View>
      ))}
      {activity.length > 10 && !loanId ? <Text style={s.muted}>{t('Latest 10 of {n}. The full log is on the website.', { n: activity.length })}</Text> : null}
      {loanId ? ( // the activity list is only sent to people with the audit right, so the link shows only to them
        <Pressable style={s.logLink} onPress={() => router.push(`/loan/activity/${loanId}`)} accessibilityRole="link" accessibilityLabel={t('Show full log')}>
          <BtnContent en="Show full log" label={t('Show full log')} icon="list-outline" tint={color.cloth} textStyle={s.logLinkText} />
        </Pressable>
      ) : null}
    </Card>
  );
}

/** Renders only what the server lists in `actions` (the app never decides availability). Two equal buttons per line; red ones cannot be undone. */
export function ActionsCard({ actions, onAction, disabled }: { actions: string[]; onAction: (key: string) => void; disabled?: Record<string, string> }) {
  const t = useT();
  const why = Object.entries(disabled ?? {});
  if (actions.length === 0 && why.length === 0) return null;
  let soon = false;
  return (
    <View style={s.actionsWrap}>
      <View style={s.actions}>
        {actions.map((a) => {
          const label = t(ACTION_LABELS[a] ?? a.replace(/_/g, ' '));
          if (isPaymentKind(a) || a === 'release_item' || a === 'renew' || isConfirmAction(a)) {
            const close = isDestructiveAction(a);
            return (
              <Pressable
                key={a}
                style={({ pressed }) => [s.actionBtn, s.actionLive, close && s.actionClose, pressed && s.pressed]}
                onPress={() => onAction(a)}
                accessibilityRole="button"
                accessibilityLabel={label}
              >
                <BtnContent en={ACTION_LABELS[a] ?? a} label={label} tint={close ? color.danger : color.onCloth} textStyle={s.actionText} />
              </Pressable>
            );
          }
          soon = true;
          return (
            <View key={a} style={s.actionBtn} accessible accessibilityRole="button" accessibilityState={{ disabled: true }} accessibilityLabel={`${label}, ${t('coming soon')}`}>
              <Text style={s.actionText} numberOfLines={1}>{label}</Text>
            </View>
          );
        })}
      </View>
      {soon ? <Text style={s.muted}>{t('Other actions: coming soon')}</Text> : null}
      {why.map(([key, reason]) => (
        <Text key={key} style={s.muted} accessibilityLabel={`${t(ACTION_LABELS[key] ?? key.replace(/_/g, ' '))}: ${reason}`}>{`${t(ACTION_LABELS[key] ?? key.replace(/_/g, ' '))}: ${reason}`}</Text>
      ))}
    </View>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
  cardHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, minHeight: 24 },
  cardTitle: { color: color.ink, fontSize: font.body, fontWeight: '600' },

  row: { flexDirection: 'row', justifyContent: 'space-between', gap: space.md, paddingVertical: 2 },
  rowLabel: { color: color.soft, fontSize: font.small, flexShrink: 1 },
  rowValue: { color: color.ink, fontSize: font.body, flexShrink: 1, textAlign: 'right' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', marginTop: space.xs },
  cell: { paddingVertical: space.xs + 2, paddingRight: space.sm, gap: 2 },
  cellLabel: { color: color.soft, fontSize: 12, lineHeight: 16, fontWeight: '500' },
  cellValue: { color: color.ink, fontSize: font.body, lineHeight: 22 },
  bold: { fontWeight: '600' },

  hero: { backgroundColor: color.card, borderRadius: radius.lg, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.xs },
  who: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  whoMain: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: space.sm, minHeight: 52 },
  whoName: { color: color.ink, fontSize: font.body, lineHeight: 22, fontWeight: '600' },
  whoSub: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  call: { width: 48, height: 48, borderRadius: 24, backgroundColor: color.cloth, alignItems: 'center', justifyContent: 'center' },
  heroLine: { height: 1, backgroundColor: color.line, marginVertical: space.sm },
  bigLabel: { color: color.soft, fontSize: font.small, fontWeight: '500' },
  big: { color: color.cloth, fontSize: 30, lineHeight: 38, fontWeight: '700' },

  note: { color: color.soft, fontSize: font.small, lineHeight: 19, marginTop: space.xs },
  muted: { color: color.soft, fontSize: font.small, lineHeight: 19 },
  pressed: { opacity: 0.6 },

  pair: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm }, // the two tiles stack on very narrow phones (about 340dp and under)
  pairLate: { },
  stat: { flexGrow: 1, flexBasis: 140, backgroundColor: color.paper, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.sm + 2, gap: 2 },
  statValue: { color: color.cloth, fontSize: font.title + 1, lineHeight: 28, fontWeight: '700' },
  chipsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  fact: { color: color.ink, backgroundColor: color.paper, borderWidth: 1, borderColor: color.line, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 5, fontSize: 13, lineHeight: 18, fontWeight: '500', overflow: 'hidden' },
  weightSmall: { fontSize: font.small + 1, lineHeight: 20 },
  payIcon: { width: 34, height: 34, borderRadius: 17, backgroundColor: color.card, borderWidth: 1, borderColor: color.line, alignItems: 'center', justifyContent: 'center' },
  tile: { backgroundColor: color.paper, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.sm + 2, gap: space.sm },
  num: { width: 26, height: 26, borderRadius: 13, backgroundColor: color.cloth, alignItems: 'center', justifyContent: 'center', marginTop: 1 },
  numText: { color: color.onCloth, fontSize: 13, lineHeight: 17, fontWeight: '700' },
  values: { flexDirection: 'row', alignItems: 'flex-end', gap: space.md },
  valueMain: { flex: 1.2, gap: 2 },
  valueSide: { flex: 1, gap: 2, alignItems: 'flex-end' },
  valueBig: { color: color.cloth, fontSize: font.title, lineHeight: 28, fontWeight: '700' },
  valueSmall: { color: color.ink, fontSize: font.body, lineHeight: 22, fontWeight: '500' },
  weights: { flexDirection: 'row', backgroundColor: color.card, borderRadius: radius.sm, borderWidth: 1, borderColor: color.line },
  weight: { flex: 1, paddingVertical: space.sm, paddingHorizontal: space.sm, gap: 2, justifyContent: 'space-between' },
  weightSep: { borderLeftWidth: 1, borderLeftColor: color.line },
  weightValue: { color: color.ink, fontSize: font.body, lineHeight: 22, fontWeight: '500' },
  huid: { alignSelf: 'flex-start', color: color.soft, backgroundColor: color.card, borderWidth: 1, borderColor: color.line, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3, fontSize: 12, lineHeight: 16, fontWeight: '600', overflow: 'hidden' },
  item: { gap: space.xs },
  itemSep: { borderTopWidth: 1, borderTopColor: color.line, paddingTop: space.sm, marginTop: space.xs },
  itemTop: { flexDirection: 'row', alignItems: 'flex-start', justifyContent: 'space-between', gap: space.sm },
  blockTitle: { color: color.ink, fontSize: font.body, lineHeight: 22, fontWeight: '600' },
  tag: { color: color.soft, fontSize: 12, fontWeight: '600', backgroundColor: '#ece7e1', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, overflow: 'hidden' },
  late: { color: color.danger, backgroundColor: color.dangerBg, fontSize: 12, fontWeight: '600', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, overflow: 'hidden' },

  pay: { gap: 4 },
  payTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm },
  payAmount: { color: color.ink, fontSize: font.body + 2, lineHeight: 24, fontWeight: '700', maxWidth: '50%', flexShrink: 0, textAlign: 'right' },
  split3: { flexDirection: 'row', flexWrap: 'wrap', columnGap: space.md, rowGap: 2 }, // wraps instead of cutting an amount
  splitText: { color: color.soft, fontSize: 12, lineHeight: 16 },

  checks: { flexDirection: 'row', gap: space.sm },
  check: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: space.sm, minHeight: touch, borderRadius: radius.md, paddingHorizontal: space.sm },
  checkText: { fontSize: font.small + 1, fontWeight: '600', flexShrink: 1 },

  log: { gap: 2 },
  logRow: { flexDirection: 'row', gap: space.sm },
  rail: { width: 14, alignItems: 'center', paddingTop: 7 },
  dot: { width: 10, height: 10, borderRadius: 5, backgroundColor: color.cloth },
  railLine: { flex: 1, width: 2, backgroundColor: color.line, marginTop: 2 },
  logBody: { flex: 1, gap: 2, paddingBottom: space.md },
  logText: { color: color.ink, fontSize: font.body, lineHeight: 22 },
  logLink: { minHeight: touch, justifyContent: 'center', alignItems: 'flex-start' },
  logLinkText: { fontSize: font.body, fontWeight: '600' },

  actionsWrap: { gap: space.sm },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  actionBtn: { flexGrow: 1, flexBasis: '47%', minHeight: 48, paddingHorizontal: space.md, borderRadius: radius.md, backgroundColor: '#ece7e1', alignItems: 'center', justifyContent: 'center', opacity: 0.6 },
  actionText: { color: color.soft, fontSize: font.body, fontWeight: '600' },
  actionLive: { opacity: 1, backgroundColor: color.cloth },
  actionClose: { backgroundColor: color.card, borderWidth: 1, borderColor: color.danger },
});
