import { memo } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from './i18n';
import { color, font, radius, space, touch } from './theme';
import type { CustomerListItem } from './types/customer';

const AVATAR = 44;

/** Round oxblood-tint circle with the first letter of the name. */
export function Avatar({ name, size = AVATAR }: { name: string; size?: number }) {
  const letter = (name.trim().charAt(0) || '?').toUpperCase();
  return (
    <View style={[s.avatar, { width: size, height: size, borderRadius: size / 2 }]} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <Text style={[s.avatarText, { fontSize: size * 0.42 }]}>{letter}</Text>
    </View>
  );
}

function CustomerCardBase({ customer, onPress }: { customer: CustomerListItem; onPress?: (customer: CustomerListItem) => void }) {
  const t = useT();
  const hasActive = customer.active_loans > 0;
  const parts = [customer.mobile, customer.customer_code].filter(Boolean).join(', ');
  return (
    <Pressable
      style={({ pressed }) => [s.card, pressed && { opacity: 0.85 }]}
      onPress={() => onPress?.(customer)}
      accessibilityRole="button"
      accessibilityLabel={`${t('Customer')} ${customer.name}${parts ? `, ${parts}` : ''}${hasActive ? `, ${t('{n} active', { n: customer.active_loans })}, ${t('Outstanding')} ${customer.outstanding_formatted}` : ''}`}
    >
      <Avatar name={customer.name} />
      <View style={s.mid}>
        <Text style={s.name} numberOfLines={1}>{customer.name}</Text>
        {parts ? <Text style={s.sub} numberOfLines={1}>{[customer.mobile, customer.customer_code ? `#${customer.customer_code}` : null].filter(Boolean).join('  ·  ')}</Text> : null}
      </View>
      {hasActive ? (
        <View style={s.right}>
          <Text style={s.active}>{t('{n} active', { n: customer.active_loans })}</Text>
          <Text style={s.amount} numberOfLines={1}>{customer.outstanding_formatted}</Text>
        </View>
      ) : null}
    </Pressable>
  );
}

export const CustomerCard = memo(CustomerCardBase);

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, minHeight: touch, flexDirection: 'row', alignItems: 'center', gap: space.md },
  avatar: { backgroundColor: 'rgba(122,26,29,0.12)', alignItems: 'center', justifyContent: 'center' },
  avatarText: { color: color.cloth, fontWeight: '600' },
  mid: { flex: 1, gap: 2 },
  name: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  sub: { color: color.soft, fontSize: font.small },
  code: { color: color.soft, fontSize: 12 },
  right: { alignItems: 'flex-end', maxWidth: '42%', gap: 2 },
  active: { color: color.ok, backgroundColor: color.okBg, fontSize: 12, lineHeight: 16, fontWeight: '600', borderRadius: 999, paddingHorizontal: 8, paddingVertical: 2, overflow: 'hidden' },
  amount: { color: color.ink, fontSize: font.body, lineHeight: 22, fontWeight: '700' },
});
