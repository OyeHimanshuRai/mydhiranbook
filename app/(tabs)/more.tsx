import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../../src/auth';
import { color, font, radius, space, touch } from '../../src/theme';
import { GateCard, ScreenHeader, useGate } from '../../src/ui';

const MODULES = [
  { name: 'Old loans', hint: 'Paper-book loans' },
  { name: 'Reports', hint: 'Password protected' },
  { name: 'Settings', hint: 'Rates and receipts' },
];

export default function More() {
  const { profile, signOut } = useAuth();
  const gate = useGate();
  if (!profile) return null;

  return (
    <View style={s.page}>
      <ScreenHeader title={profile.shop?.name ?? 'MyDhiranBook'} sub={profile.user.name} />
      <ScrollView contentContainerStyle={s.body}>
        {gate ? <GateCard gate={gate} /> : (
          <View style={s.grid}>
            {MODULES.filter((m) => m.name !== 'Reports' || profile.permissions.includes('dhiran.reports')).map((m) => (
              <View key={m.name} style={s.tile}>
                <Text style={s.tileName}>{m.name}</Text>
                <Text style={s.tileHint}>{m.hint}</Text>
                <Text style={s.soon}>Coming soon</Text>
              </View>
            ))}
          </View>
        )}
        <Pressable style={s.signOut} onPress={signOut} accessibilityRole="button" accessibilityLabel="Sign out"><Text style={s.signOutText}>Sign out</Text></Pressable>
      </ScrollView>
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  body: { padding: space.md, gap: space.md },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: space.md },
  tile: { width: '47.5%', backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, minHeight: 110 },
  tileName: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  tileHint: { color: color.soft, fontSize: font.small, marginTop: 4 },
  soon: { color: color.warn, fontSize: 12, marginTop: 'auto', paddingTop: space.sm, fontWeight: '600' },
  signOut: { alignSelf: 'center', paddingHorizontal: space.lg, minHeight: touch, justifyContent: 'center', marginTop: space.md },
  signOutText: { color: color.cloth, fontWeight: '700', fontSize: font.body },
});
