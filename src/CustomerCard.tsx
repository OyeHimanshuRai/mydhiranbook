import { memo } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from './i18n';
import { color, font, space } from './theme';
import type { CustomerListItem } from './types/customer';

const AVATAR = 46;

// [background, letter]: one is picked from the name, so the same person always gets the same colour and rows are easy to tell apart.
const TINTS = [['#f1dede', '#7a1a1d'], ['#e3eaf7', '#1d2a4a'], ['#e6f4ea', '#1b6b3a'], ['#fdf3e0', '#92590a'], ['#ece7f5', '#4a2d7a']] as const;

/** Round tinted circle with the first letter of the name. */
export function Avatar({ name, size = AVATAR }: { name: string; size?: number }) {
  const letter = (name.trim().charAt(0) || '?').toUpperCase();
  const [bg, fg] = TINTS[[...name].reduce((n, c) => n + c.charCodeAt(0), 0) % TINTS.length];
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: bg, alignItems: 'center', justifyContent: 'center' }} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <Text style={{ color: fg, fontSize: size * 0.42, fontWeight: '600' }}>{letter}</Text>
    </View>
  );
}

/** One row of the customers list: name and mobile on the left (money under them when something is owed), loan state on the right. */
function CustomerCardBase({ customer, onPress }: { customer: CustomerListItem; onPress?: (customer: CustomerListItem) => void }) {
  const t = useT();
  const hasActive = customer.active_loans > 0;
  const mobile = customer.mobile ?? ''; // the customer code is a running number: it reads like a row index here, so it shows only on the profile
  // The same four states the web's customer table shows.
  const state = {
    evidence: { text: t('{n} awaiting evidence', { n: customer.pending_evidence }), fg: color.warn, bg: color.warnBg },
    active: { text: t('Active loan'), fg: color.ok, bg: color.okBg },
    none: { text: t('No loan yet'), fg: color.soft, bg: '#ece7e1' },
    no_open: { text: t('No open loan'), fg: color.soft, bg: '#ece7e1' },
  }[customer.loan_state] ?? null;
  return (
    <Pressable
      style={({ pressed }) => [s.row, pressed && { opacity: 0.6 }]}
      onPress={() => onPress?.(customer)}
      accessibilityRole="button"
      accessibilityLabel={`${t('Customer')} ${customer.name}${mobile ? `, ${mobile}` : ''}${state ? `, ${state.text}` : ''}${hasActive ? `, ${t('Outstanding')} ${customer.outstanding_formatted}` : ''}`}
    >
      <Avatar name={customer.name} />
      <View style={s.mid}>
        <Text style={s.name} numberOfLines={1} maxFontSizeMultiplier={1.3}>{customer.name}</Text>
        {mobile ? <Text style={s.sub} numberOfLines={1} maxFontSizeMultiplier={1.3}>{mobile}</Text> : null}
        {hasActive ? <Text style={s.amount} numberOfLines={1} maxFontSizeMultiplier={1.3}>{customer.outstanding_formatted}</Text> : null}
      </View>
      {state ? <Text style={[s.pill, { color: state.fg, backgroundColor: state.bg }]} numberOfLines={2} maxFontSizeMultiplier={1.2}>{state.text}</Text> : null}
    </Pressable>
  );
}

export const CustomerCard = memo(CustomerCardBase);

const s = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space.md, backgroundColor: color.card, paddingHorizontal: space.md, paddingVertical: space.sm + 4 },
  mid: { flex: 1, gap: 2 },
  name: { color: color.ink, fontSize: font.body, lineHeight: 21, fontWeight: '600' },
  sub: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  amount: { color: color.cloth, fontSize: font.body, lineHeight: 21, fontWeight: '600' },
  // One fixed column on the right, so every pill starts and ends at the same place down the list.
  pill: { width: 96, textAlign: 'center', fontSize: 11, lineHeight: 15, fontWeight: '600', borderRadius: 12, paddingHorizontal: 6, paddingVertical: 4, overflow: 'hidden' },
});
