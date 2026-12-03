import { Ionicons } from '@expo/vector-icons';
import { memo } from 'react';
import { Linking, Pressable, StyleSheet, Text, View } from 'react-native';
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

/** One row of the customers list: who, how to reach them, and what they owe (only when something is active). */
function CustomerCardBase({ customer, onPress }: { customer: CustomerListItem; onPress?: (customer: CustomerListItem) => void }) {
  const t = useT();
  const hasActive = customer.active_loans > 0;
  const sub = customer.mobile ?? ''; // the customer code is a running number: it reads like a row index here, so it shows only on the profile (search still finds it)
  const tel = (customer.mobile ?? '').replace(/[^\d+]/g, '');
  return (
    <View style={s.row}>
      <Pressable
        style={({ pressed }) => [s.main, pressed && { opacity: 0.6 }]}
        onPress={() => onPress?.(customer)}
        accessibilityRole="button"
        accessibilityLabel={`${t('Customer')} ${customer.name}${sub ? `, ${sub}` : ''}${hasActive ? `, ${t('{n} active', { n: customer.active_loans })}, ${t('Outstanding')} ${customer.outstanding_formatted}` : ''}`}
      >
        <Avatar name={customer.name} />
        <View style={s.mid}>
          <Text style={s.name} numberOfLines={1} maxFontSizeMultiplier={1.3}>{customer.name}</Text>
          {sub ? <Text style={s.sub} numberOfLines={1} maxFontSizeMultiplier={1.3}>{sub}</Text> : null}
          {hasActive ? (
            <View style={s.owes}>
              <Text style={s.amount} numberOfLines={1} maxFontSizeMultiplier={1.3}>{customer.outstanding_formatted}</Text>
              <Text style={s.active} numberOfLines={1} maxFontSizeMultiplier={1.3}>{t('{n} active', { n: customer.active_loans })}</Text>
            </View>
          ) : null}
        </View>
      </Pressable>
      {tel ? (
        <Pressable style={({ pressed }) => [s.call, pressed && { opacity: 0.6 }]} onPress={() => { void Linking.openURL(`tel:${tel}`).catch(() => undefined); }} accessibilityRole="button" accessibilityLabel={t('Call {mobile}', { mobile: customer.mobile ?? '' })}>
          <Ionicons name="call-outline" size={19} color={color.cloth} />
        </Pressable>
      ) : null}
    </View>
  );
}

export const CustomerCard = memo(CustomerCardBase);

const s = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: space.sm, backgroundColor: color.card, paddingHorizontal: space.md },
  main: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: space.md, paddingVertical: space.sm + 4 },
  mid: { flex: 1, gap: 2 },
  name: { color: color.ink, fontSize: font.body, lineHeight: 21, fontWeight: '600' },
  sub: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  owes: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', columnGap: space.sm, marginTop: 2 },
  amount: { color: color.cloth, fontSize: font.body, lineHeight: 21, fontWeight: '600' },
  active: { color: color.ok, backgroundColor: color.okBg, fontSize: 11, lineHeight: 15, fontWeight: '600', borderRadius: 999, paddingHorizontal: 7, paddingVertical: 1, overflow: 'hidden' },
  call: { width: 40, height: 40, borderRadius: 20, borderWidth: 1, borderColor: color.line, alignItems: 'center', justifyContent: 'center' },
});
