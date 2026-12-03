import { useRouter } from 'expo-router';
import { memo } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { CustomerAvatar } from './CustomerCard';
import { useT } from './i18n';
import { color, font, radius, space, toneFor, touch } from './theme';

export type Loan = {
  id: number;
  number: string;
  status: string;
  status_label: string;
  customer: { id: number; name: string; mobile: string | null; has_photo?: boolean } | null;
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
      <View style={s.body}>
        <View style={s.top}>
          <Text style={s.number} numberOfLines={1} maxFontSizeMultiplier={1.3}>{loan.number}</Text>
          <View style={[s.pill, { backgroundColor: tone.bg }]}>
            <Text style={[s.pillText, { color: tone.fg }]} numberOfLines={1} maxFontSizeMultiplier={1.3}>{t(loan.status_label)}</Text>
          </View>
        </View>
        <View style={s.who}>
          {loan.customer ? <CustomerAvatar id={loan.customer.id} name={loan.customer.name} hasPhoto={loan.customer.has_photo} size={40} /> : null}
          <View style={s.whoText}>
            <Text style={s.name} numberOfLines={1} maxFontSizeMultiplier={1.3}>{who}</Text>
            {loan.customer?.mobile ? <Text style={s.mobile} numberOfLines={1}>{loan.customer.mobile}</Text> : null}
          </View>
        </View>
        <View style={s.rule} />
        <View style={s.money}>
          <View style={s.colMain}>
            <Text style={s.label} numberOfLines={1}>{t('Outstanding')}</Text>
            <Text style={s.amountMain} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.75} maxFontSizeMultiplier={1.3}>{loan.outstanding_formatted}</Text>
          </View>
          <View style={s.side}>
            <View style={s.sideRow}>
              <Text style={s.label} numberOfLines={1}>{t('Principal')}</Text>
              <Text style={s.amount} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} maxFontSizeMultiplier={1.3}>{loan.principal_formatted}</Text>
            </View>
            <View style={s.sideRow}>
              <Text style={s.label} numberOfLines={1}>{t('Maturity')}</Text>
              <Text style={s.amount} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8} maxFontSizeMultiplier={1.3}>{matures ?? '-'}</Text>
            </View>
          </View>
        </View>
      </View>
    </Pressable>
  );
}

export const LoanCard = memo(LoanCardBase);

const s = StyleSheet.create({
  card: { flexDirection: 'row', backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, minHeight: touch, overflow: 'hidden' },
  body: { flex: 1, padding: space.md, gap: space.xs },
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm },
  number: { color: color.ink, fontSize: font.body + 1, lineHeight: 24, fontWeight: '700', flexShrink: 1 },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  pillText: { fontSize: 12, lineHeight: 16, fontWeight: '600' },
  who: { flexDirection: 'row', alignItems: 'center', gap: space.sm },
  whoText: { flex: 1, gap: 1 },
  name: { color: color.ink, fontSize: font.body, lineHeight: 22 },
  mobile: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  rule: { height: 1, backgroundColor: color.line, marginVertical: space.xs },
  money: { flexDirection: 'row', alignItems: 'flex-end', gap: space.sm },
  colMain: { flex: 1, gap: 2 },
  side: { flex: 1.1, gap: 2 },
  sideRow: { flexDirection: 'row', alignItems: 'baseline', justifyContent: 'space-between', gap: space.sm },
  label: { color: color.soft, fontSize: 12, lineHeight: 16, fontWeight: '500' },
  amount: { color: color.ink, fontSize: font.small + 1, lineHeight: 20, fontWeight: '500' },
  amountMain: { color: color.ink, fontSize: font.body + 2, lineHeight: 24, fontWeight: '700' },
});
