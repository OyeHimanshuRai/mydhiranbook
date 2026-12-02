import { useRouter } from 'expo-router';
import { ReactNode } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from './i18n';
import { formatDate } from './LoanCard';
import { isPaymentKind } from './payments/types';
import { color, font, radius, space, touch } from './theme';
import { ACTION_LABELS, isConfirmAction, isDestructiveAction, LoanDetail, LoanItem, LoanPayment } from './types/loan';

export function Card({ title, children }: { title: string; children: ReactNode }) {
  const t = useT();
  return (
    <View style={s.card}>
      <Text style={s.cardTitle} accessibilityRole="header">{t(title)}</Text>
      {children}
    </View>
  );
}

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

const show = (v: number | string | null | undefined, unit = '') => (v === null || v === undefined || v === '' ? null : `${v}${unit}`);

export function BalanceCard({ money }: { money: LoanDetail['money'] }) {
  const t = useT();
  return (
    <Card title="Balance">
      <Text style={s.big} accessibilityLabel={`${t('Total outstanding')} ${money.total_outstanding_formatted}`}>{money.total_outstanding_formatted}</Text>
      <Text style={s.bigLabel}>{t('Total outstanding')}</Text>
      <View style={s.split}>
        <Row label="Principal" value={money.principal_formatted} />
        <Row label="Outstanding principal" value={money.outstanding_principal_formatted} />
        <Row label="Interest" value={money.outstanding_interest_formatted} />
        <Row label="Penalty" value={money.outstanding_penalty_formatted} />
      </View>
    </Card>
  );
}

export function TermsCard({ loan }: { loan: LoanDetail['loan'] }) {
  const t = useT();
  const rate = loan.interest_rate_monthly === null ? null : `${loan.interest_rate_monthly}% ${t('per month')}${loan.interest_type_label ? ` (${loan.interest_type_label})` : ''}`;
  return (
    <Card title="Terms">
      <Row label="Loan date" value={formatDate(loan.loan_date)} />
      <Row label="Maturity" value={formatDate(loan.maturity_date)} />
      <Row label="Interest counted to" value={formatDate(loan.interest_counted_to)} />
      <Row label="Tenure" value={loan.tenure_months === null ? null : `${loan.tenure_months} ${loan.tenure_months === 1 ? t('month') : t('months')}`} />
      <Row label="Interest" value={rate} />
      <Row label="LTV" value={show(loan.ltv_percent, '%')} />
      <Row label="Gold rate at pledge" value={loan.gold_rate_at_pledge_formatted} />
      {loan.brought_forward ? <Text style={s.note}>{t('Brought forward from an earlier record.')}</Text> : null}
      {loan.notes ? <Text style={s.note}>{loan.notes}</Text> : null}
    </Card>
  );
}

export function CustomerCard({ customer, onOpen }: { customer: NonNullable<LoanDetail['customer']>; onOpen: () => void }) {
  const t = useT();
  return (
    <Card title="Customer">
      <Pressable style={({ pressed }) => [s.link, pressed && s.pressed]} onPress={onOpen} accessibilityRole="button" accessibilityLabel={t('Open customer {name}', { name: customer.name })}>
        <Text style={s.linkText}>{customer.name}</Text>
      </Pressable>
      {customer.mobile ? (
        <Pressable
          style={({ pressed }) => [s.link, pressed && s.pressed]}
          onPress={() => void Linking.openURL(`tel:${customer.mobile}`).catch(() => undefined)}
          accessibilityRole="button"
          accessibilityLabel={t('Call {name} on {mobile}', { name: customer.name, mobile: customer.mobile })}
        >
          <Text style={s.linkText}>{customer.mobile}</Text>
        </Pressable>
      ) : null}
    </Card>
  );
}

function ItemBlock({ item }: { item: LoanItem }) {
  const kind = [item.metal, item.purity_label ?? show(item.purity)].filter(Boolean).join(' ');
  return (
    <View style={s.block}>
      <View style={s.blockTop}>
        <Text style={s.blockTitle}>{item.description}</Text>
        <Text style={s.tag}>{item.status_label}</Text>
      </View>
      <Row label="Metal" value={kind} />
      <Row label="Gross weight" value={show(item.gross_weight, ' g')} />
      <Row label="Net weight" value={show(item.net_weight, ' g')} />
      <Row label="Fine weight" value={show(item.fine_weight, ' g')} />
      <Row label="Market value" value={item.market_value_formatted} />
      <Row label="Loan value" value={item.loan_value_formatted} />
      <Row label="HUID" value={item.huid} />
    </View>
  );
}

export function ItemsCard({ items }: { items: LoanItem[] }) {
  const t = useT();
  return (
    <Card title="Pledged items">
      {items.length === 0 ? <Text style={s.muted}>{t('No items recorded.')}</Text> : items.map((i) => <ItemBlock key={i.id} item={i} />)}
    </Card>
  );
}

export function InstallmentCard({ inst }: { inst: NonNullable<LoanDetail['installment']> }) {
  const t = useT();
  const due = formatDate(inst.due_date);
  return (
    <Card title="Next installment">
      <View style={s.blockTop}>
        <Text style={s.amount}>{inst.amount_formatted}</Text>
        {inst.late ? <Text style={s.late}>{t('Late')}</Text> : null}
      </View>
      <Row label="Due" value={due} />
      <Row label={inst.late ? 'Days late' : 'Days left'} value={String(Math.abs(inst.days))} />
      {inst.collectable ? null : <Text style={s.muted}>{t('Not collectable yet.')}</Text>}
    </Card>
  );
}

function PaymentBlock({ p }: { p: LoanPayment }) {
  const t = useT();
  const meta = [formatDate(p.date), p.method_label].filter(Boolean).join(' · ');
  return (
    <View style={s.block} accessible accessibilityLabel={`${p.type_label}, ${meta}, ${p.amount_formatted}. ${t('Principal')} ${p.principal_formatted}, ${t('Interest')} ${p.interest_formatted}, ${t('Penalty')} ${p.penalty_formatted}`}>
      <View style={s.blockTop}>
        <Text style={s.blockTitle}>{p.type_label}</Text>
        <Text style={s.amount}>{p.amount_formatted}</Text>
      </View>
      {meta ? <Text style={s.muted}>{meta}</Text> : null}
      <Text style={s.muted}>{t('Principal')} {p.principal_formatted} · {t('Interest')} {p.interest_formatted} · {t('Penalty')} {p.penalty_formatted}</Text>
    </View>
  );
}

export function PaymentsCard({ payments }: { payments: LoanPayment[] }) {
  const t = useT();
  return (
    <Card title="Payments">
      {payments.length === 0 ? <Text style={s.muted}>{t('No payments yet.')}</Text> : payments.map((p) => <PaymentBlock key={p.id} p={p} />)}
    </Card>
  );
}

function Check({ ok, label }: { ok: boolean; label: string }) {
  const t = useT();
  return (
    <View style={s.check} accessible accessibilityLabel={`${t(label)}: ${ok ? t('done') : t('missing')}`}>
      <Text style={[s.mark, { color: ok ? color.ok : color.danger }]}>{ok ? '✓' : '✗'}</Text>
      <Text style={s.rowValue}>{t(label)}</Text>
    </View>
  );
}

export function EvidenceCard({ evidence }: { evidence: LoanDetail['evidence'] }) {
  return (
    <Card title="Evidence">
      <Check ok={evidence.item_photo} label="Item photo" />
      <Check ok={evidence.id_proof} label="ID proof" />
    </Card>
  );
}

export function ActivityCard({ activity, loanId }: { activity: NonNullable<LoanDetail['activity']>; loanId?: number }) {
  const t = useT();
  const router = useRouter();
  return (
    <Card title="Activity">
      {activity.length === 0 ? <Text style={s.muted}>{t('No activity yet.')}</Text> : activity.slice(0, 10).map((a, i) => ( // ponytail: latest 10 only; full log stays on the website
        <View key={`${a.when}-${i}`} style={s.block}>
          <Text style={[s.rowValue, { textAlign: 'left' }]}>{a.summary}</Text>
          <Text style={s.muted}>{[formatDate(a.when) ?? a.when, a.who].filter(Boolean).join(' · ')}</Text>
        </View>
      ))}
      {activity.length > 10 && !loanId ? <Text style={s.muted}>{t('Latest 10 of {n}. The full log is on the website.', { n: activity.length })}</Text> : null}
      {loanId ? ( // the activity list is only sent to people with the audit right, so the link shows only to them
        <Pressable style={s.logLink} onPress={() => router.push(`/loan/activity/${loanId}`)} accessibilityRole="link" accessibilityLabel={t('Show full log')}>
          <Text style={s.logLinkText}>{t('Show full log')}</Text>
        </Pressable>
      ) : null}
    </Card>
  );
}

/** Renders only what the server lists in `actions` (the app never decides availability). Every known key is live (it opens a sheet); an unknown key stays disabled. */
export function ActionsCard({ actions, onAction }: { actions: string[]; onAction: (key: string) => void }) {
  const t = useT();
  if (actions.length === 0) return null;
  let soon = false;
  return (
    <Card title="Actions">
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
                <Text style={[s.actionText, { color: close ? color.danger : color.onCloth }]}>{label}</Text>
              </Pressable>
            );
          }
          soon = true;
          return (
            <View key={a} style={s.actionBtn} accessible accessibilityRole="button" accessibilityState={{ disabled: true }} accessibilityLabel={`${label}, ${t('coming soon')}`}>
              <Text style={s.actionText}>{label}</Text>
            </View>
          );
        })}
      </View>
      {soon ? <Text style={s.muted}>{t('Other actions: coming soon')}</Text> : null}
    </Card>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
  cardTitle: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  row: { flexDirection: 'row', justifyContent: 'space-between', gap: space.md, paddingVertical: 2 },
  rowLabel: { color: color.soft, fontSize: font.small, flexShrink: 1 },
  rowValue: { color: color.ink, fontSize: font.body, flexShrink: 1, textAlign: 'right' },
  bold: { fontWeight: '700' },
  big: { color: color.cloth, fontSize: font.big, fontWeight: '700' },
  bigLabel: { color: color.soft, fontSize: font.small, marginTop: -space.sm },
  split: { gap: 2, marginTop: space.xs },
  note: { color: color.soft, fontSize: font.small, lineHeight: 19 },
  link: { minHeight: touch, justifyContent: 'center' },
  linkText: { color: color.accent, fontSize: font.body, fontWeight: '600', textDecorationLine: 'underline' },
  pressed: { opacity: 0.6 },
  block: { borderTopWidth: 1, borderTopColor: color.line, paddingTop: space.sm, gap: 2 },
  blockTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm },
  blockTitle: { color: color.ink, fontSize: font.body, fontWeight: '600', flexShrink: 1 },
  tag: { color: color.soft, fontSize: 12, fontWeight: '700', backgroundColor: '#ece7e1', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, overflow: 'hidden' },
  late: { color: color.danger, backgroundColor: color.dangerBg, fontSize: 12, fontWeight: '700', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, overflow: 'hidden' },
  amount: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  muted: { color: color.soft, fontSize: font.small, lineHeight: 19 },
  logLink: { minHeight: touch, justifyContent: 'center' },
  logLinkText: { color: color.cloth, fontSize: font.body, fontWeight: '700' },
  check: { flexDirection: 'row', alignItems: 'center', gap: space.sm, minHeight: touch },
  mark: { fontSize: font.title, fontWeight: '700', width: 28, textAlign: 'center' },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  actionBtn: { minHeight: touch, paddingHorizontal: space.md, borderRadius: radius.md, backgroundColor: '#ece7e1', justifyContent: 'center', opacity: 0.6 },
  actionText: { color: color.soft, fontSize: font.body, fontWeight: '700' },
  actionLive: { opacity: 1, backgroundColor: color.cloth },
  actionClose: { backgroundColor: color.card, borderWidth: 1, borderColor: color.danger },
});
