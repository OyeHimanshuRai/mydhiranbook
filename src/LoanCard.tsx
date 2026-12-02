import { useRouter } from 'expo-router';
import { memo } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from './i18n';
import { color, font, radius, space, toneFor, touch } from './theme';

export type Loan = {
  id: number;
  number: string;
  status: string;
  status_label: string;
  customer: { id: number; name: string; mobile: string | null } | null;
  principal: number | string;
  principal_formatted: string;
  outstanding: number | string;
  outstanding_formatted: string;
  loan_date: string | null;
  maturity_date: string | null;
};

/** "2027-03-12" -> "12 Mar 2027". Parsed by hand so the day never shifts with the phone's timezone. */
export function formatDate(iso: string | null): string | null {
  if (!iso) return null;
  const [y, m, d] = iso.slice(0, 10).split('-').map(Number);
  if (!y || !m || !d) return null;
  return new Date(y, m - 1, d).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
}

function LoanCardBase({ loan }: { loan: Loan }) {
  const router = useRouter();
  const t = useT();
  const tone = toneFor(loan.status);
  const matures = formatDate(loan.maturity_date);
  const who = loan.customer?.name ?? t('No customer');
  return (
    <Pressable
      style={({ pressed }) => [s.card, pressed && { opacity: 0.85, backgroundColor: color.paper }]}
      onPress={() => router.push(`/loan/${loan.id}`)}
      accessibilityRole="button"
      accessibilityLabel={`${t('Loan')} ${loan.number}, ${loan.status_label}, ${who}, ${t('Principal')} ${loan.principal_formatted}, ${t('Outstanding')} ${loan.outstanding_formatted}`}
    >
      <View style={s.top}>
        <Text style={s.number} numberOfLines={1}>{loan.number}</Text>
        <View style={[s.pill, { backgroundColor: tone.bg }]}>
          <Text style={[s.pillText, { color: tone.fg }]}>{t(loan.status_label)}</Text>
        </View>
      </View>
      <Text style={s.name} numberOfLines={1}>{who}</Text>
      {loan.customer?.mobile ? <Text style={s.mobile}>{loan.customer.mobile}</Text> : null}
      <View style={s.money}>
        <View style={s.col}>
          <Text style={s.label}>{t('Principal')}</Text>
          <Text style={s.amount}>{loan.principal_formatted}</Text>
        </View>
        <View style={s.col}>
          <Text style={s.label}>{t('Outstanding')}</Text>
          <Text style={s.amount}>{loan.outstanding_formatted}</Text>
        </View>
      </View>
      {matures ? <Text style={s.matures}>{t('Matures {date}', { date: matures })}</Text> : null}
    </Pressable>
  );
}

export const LoanCard = memo(LoanCardBase);

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, minHeight: touch, gap: 2 },
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm },
  number: { color: color.ink, fontSize: font.body, fontWeight: '700', flexShrink: 1 },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  pillText: { fontSize: 12, fontWeight: '700' },
  name: { color: color.ink, fontSize: font.body, marginTop: space.sm },
  mobile: { color: color.soft, fontSize: font.small },
  money: { flexDirection: 'row', gap: space.md, marginTop: space.sm },
  col: { flex: 1 },
  label: { color: color.soft, fontSize: 12 },
  amount: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  matures: { color: color.soft, fontSize: font.small, marginTop: space.sm },
});
