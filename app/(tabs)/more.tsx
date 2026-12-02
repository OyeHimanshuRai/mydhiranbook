import { useRouter } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { AppLockSwitch } from '../../src/AppLockSwitch';
import { useAuth } from '../../src/auth';
import { useT } from '../../src/i18n';
import { LanguageRow } from '../../src/LanguageRow';
import { color, font, radius, space, touch } from '../../src/theme';
import { GateCard, ScreenHeader, useGate } from '../../src/ui';

// An entry shows only for people who hold the permission the website needs for that page (the server checks again on every call).
const MENU = [
  { name: 'Account', hint: 'Your access, referral link, devices', href: '/account', permission: 'dhiran.view' },
  { name: 'Old loans', hint: 'Bring in paper-book loans', href: '/old-loans', permission: 'dhiran.create' },
  { name: 'Reports', hint: 'Password protected', href: '/reports', permission: 'dhiran.reports' },
  { name: 'Settings', hint: 'Defaults, receipts, notifications', href: '/settings', permission: 'dhiran.settings' },
  { name: 'Staff', hint: 'Add people, change who they are, switch off', href: '/staff', permission: 'staff.view' },
  { name: 'Roles', hint: 'What each role may do', href: '/roles', permission: 'settings.edit' },
] as const;

export default function More() {
  const { profile, signOut } = useAuth();
  const router = useRouter();
  const gate = useGate();
  const t = useT();
  if (!profile) return null;

  return (
    <View style={s.page}>
      <ScreenHeader title={profile.shop?.name ?? 'MyDhiranBook'} sub={profile.user.name} />
      <ScrollView contentContainerStyle={s.body}>
        {gate ? <GateCard gate={gate} /> : (
          <>
            <View style={s.menu}>
              {MENU.filter((m) => profile.permissions.includes(m.permission)).map((m) => (
                <Pressable
                  key={m.name}
                  style={({ pressed }) => [s.row, pressed && { backgroundColor: color.paper }]}
                  onPress={() => router.push(m.href)}
                  accessibilityRole="button"
                  accessibilityLabel={`${t(m.name)}. ${t(m.hint)}`}
                >
                  <View style={{ flex: 1 }}>
                    <Text style={s.name}>{t(m.name)}</Text>
                    <Text style={s.hint}>{t(m.hint)}</Text>
                  </View>
                  <Text style={s.go}>›</Text>
                </Pressable>
              ))}
            </View>
            <AppLockSwitch />
          </>
        )}
        <LanguageRow />
        <Pressable style={s.signOut} onPress={signOut} accessibilityRole="button" accessibilityLabel={t('Sign out')}><Text style={s.signOutText}>{t('Sign out')}</Text></Pressable>
      </ScrollView>
    </View>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.paper },
  body: { padding: space.md, gap: space.md },
  menu: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, overflow: 'hidden' },
  row: { minHeight: touch + space.md, flexDirection: 'row', alignItems: 'center', gap: space.md, paddingHorizontal: space.md, paddingVertical: space.sm, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: color.line },
  name: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  hint: { color: color.soft, fontSize: font.small, marginTop: 2 },
  go: { color: color.soft, fontSize: font.title },
  signOut: { alignSelf: 'center', paddingHorizontal: space.lg, minHeight: touch, justifyContent: 'center', marginTop: space.md },
  signOutText: { color: color.cloth, fontWeight: '700', fontSize: font.body },
});
