import { Ionicons } from '@expo/vector-icons';
import { useFocusEffect } from 'expo-router';
import { ReactNode, useCallback, useEffect, useRef, useState } from 'react';
import { Animated, BackHandler, Pressable, StyleSheet, Text, TextInput, type TextInputInstance, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useT } from './i18n';
import { color, font, radius, space } from './theme';

export type AppBarSearch = { value: string; onChange: (v: string) => void; placeholder: string; maxLength?: number; keepActions?: boolean };
export type AppBarFilter = { count: number; onPress: () => void };

/**
 * The top bar of every screen. No back button (the system back gesture / button does that).
 * Title (+ small line under it) on the left; on the right an optional search icon that expands into a text field inside the bar,
 * an optional filter button (badge = number of active filters) that the screen wires to a FilterSheet, and any extra `actions`.
 */
export function AppBar({ title, sub, search, filter, actions, children }: { title: string; sub?: string; search?: AppBarSearch; filter?: AppBarFilter; actions?: ReactNode; children?: ReactNode }) {
  const insets = useSafeAreaInsets();
  const t = useT();
  const [open, setOpen] = useState(!!search?.value);
  const grow = useRef(new Animated.Value(search?.value ? 1 : 0)).current;
  const input = useRef<TextInputInstance>(null);

  // A search that arrives from outside (e.g. a notice link) opens the field so the person can see and clear it.
  useEffect(() => { if (search?.value && !open) setOpen(true); }, [search?.value, open]);

  useEffect(() => {
    Animated.timing(grow, { toValue: open ? 1 : 0, duration: 180, useNativeDriver: true }).start();
    if (open) { const id = setTimeout(() => input.current?.focus(), 60); return () => clearTimeout(id); }
  }, [open, grow]);

  const close = () => { search?.onChange(''); setOpen(false); };
  // The phone's back button first closes an open search, then leaves the screen.
  useFocusEffect(useCallback(() => { // only while this screen is the one on show
    if (!open) return;
    const sub = BackHandler.addEventListener('hardwareBackPress', () => { close(); return true; });
    return () => sub.remove();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]));

  return (
    <View style={[s.bar, { paddingTop: insets.top + space.sm }]}>
      <View style={s.row}>
        {open && search ? (
          <Animated.View style={[s.field, { opacity: grow, transform: [{ translateX: grow.interpolate({ inputRange: [0, 1], outputRange: [48, 0] }) }] }]}>
            <Ionicons name="search" size={20} color={color.soft} />
            <TextInput
              ref={input}
              style={s.input}
              value={search.value}
              onChangeText={search.onChange}
              maxLength={search.maxLength ?? 100}
              placeholder={search.placeholder}
              placeholderTextColor="#a8a29e"
              autoCapitalize="none"
              autoCorrect={false}
              returnKeyType="search"
              accessibilityLabel={search.placeholder}
            />
            <IconButton name="close" label={t('Close search')} dark onPress={close} />
          </Animated.View>
        ) : (
          <View style={s.titles}>
            <Text style={s.title} numberOfLines={1} maxFontSizeMultiplier={1.3} accessibilityRole="header">{title}</Text>
            {sub ? <Text style={s.sub} numberOfLines={1} maxFontSizeMultiplier={1.3}>{sub}</Text> : null}
          </View>
        )}
        {!open && search ? <IconButton name="search" label={t('Search')} onPress={() => setOpen(true)} /> : null}
        {filter ? (
          <View>
            <IconButton name="options-outline" label={filter.count ? t('Filters, {n} active', { n: filter.count }) : t('Filters')} onPress={filter.onPress} />
            {filter.count ? <View style={s.badge} pointerEvents="none"><Text style={s.badgeText}>{filter.count}</Text></View> : null}
          </View>
        ) : null}
        {!open || search?.keepActions ? actions : null}
      </View>
      {children}
    </View>
  );
}

/** A 48 x 48 icon button for the bar. `dark` = icon on the white search field instead of on the cloth. */
export function IconButton({ name, label, onPress, dark }: { name: keyof typeof Ionicons.glyphMap; label: string; onPress: () => void; dark?: boolean }) {
  return (
    <Pressable
      style={({ pressed }) => [s.icon, pressed && { backgroundColor: dark ? 'rgba(0,0,0,0.08)' : 'rgba(255,255,255,0.18)' }]}
      onPress={onPress}
      hitSlop={4}
      accessibilityRole="button"
      accessibilityLabel={label}
    >
      <Ionicons name={name} size={24} color={dark ? color.soft : color.onCloth} />
    </Pressable>
  );
}

const s = StyleSheet.create({
  bar: { backgroundColor: color.cloth, paddingHorizontal: space.md, paddingBottom: space.sm },
  row: { flexDirection: 'row', alignItems: 'center', minHeight: 56, gap: space.xs },
  titles: { flex: 1, justifyContent: 'center' },
  title: { color: color.onCloth, fontSize: font.title, lineHeight: 30, fontWeight: '600' },
  sub: { color: color.onClothSoft, fontSize: font.small, lineHeight: 18 },
  field: { flex: 1, flexDirection: 'row', alignItems: 'center', gap: space.sm, backgroundColor: color.card, borderRadius: radius.md, paddingLeft: space.md, minHeight: 48 },
  input: { flex: 1, minHeight: 48, fontSize: font.body, color: color.ink, paddingVertical: 0 },
  icon: { width: 48, height: 48, borderRadius: 24, alignItems: 'center', justifyContent: 'center' },
  badge: { position: 'absolute', top: 4, right: 2, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: color.card, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 },
  badgeText: { color: color.cloth, fontSize: 11, lineHeight: 15, fontWeight: '700' },
});
