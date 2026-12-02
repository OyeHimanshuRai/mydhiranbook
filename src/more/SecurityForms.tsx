import { useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useRef, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { useT } from '../i18n';
import { color, font, radius, space, touch } from '../theme';
import { Btn, Card, ErrorBox, ui } from './common';

/** More > Account: the two rows that open the change-password and edit-profile forms. */
export function LoginCard() {
  const router = useRouter();
  const { profile } = useAuth();
  return (
    <Card title="Your login">
      <Row label="Edit profile" hint={profile?.user.name ?? ''} onPress={() => router.push('/account/profile')} />
      <Row label="Change password" hint="Signs your other devices out" onPress={() => router.push('/account/password')} />
    </Card>
  );
}

function Row({ label, hint, onPress }: { label: string; hint: string; onPress: () => void }) {
  const t = useT();
  return (
    <Pressable style={({ pressed }) => [s.row, pressed && { opacity: 0.7 }]} onPress={onPress} accessibilityRole="button" accessibilityLabel={t(label)} accessibilityHint={t(hint)}>
      <View style={{ flex: 1 }}>
        <Text style={s.rowLabel}>{t(label)}</Text>
        {hint ? <Text style={ui.hint} numberOfLines={1}>{t(hint)}</Text> : null}
      </View>
      <Text style={s.chevron}>›</Text>
    </Pressable>
  );
}

function Input({ label, error, ...rest }: { label: string; error?: string } & React.ComponentProps<typeof TextInput>) {
  const t = useT();
  return (
    <View>
      <Text style={ui.label}>{t(label)}</Text>
      <TextInput style={[ui.input, error ? ui.inputBad : null]} placeholderTextColor={color.soft} accessibilityLabel={t(label)} {...rest} />
      {error ? <Text style={s.fieldError} accessibilityRole="alert">{t(error)}</Text> : null}
    </View>
  );
}

function Ok({ text }: { text: string }) {
  const t = useT();
  return <View style={s.ok} accessibilityLiveRegion="polite"><Text style={s.okText}>{t(text)}</Text></View>;
}

function Shell({ children }: { children: React.ReactNode }) {
  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={ui.body} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag">{children}</ScrollView>
    </KeyboardAvoidingView>
  );
}

const MIN = 12; // same rule as the website (registration and reset)

export function ChangePasswordForm() {
  const t = useT();
  const { signOut } = useAuth();
  const cache = useQueryClient();
  const [cur, setCur] = useState('');
  const [pw, setPw] = useState('');
  const [again, setAgain] = useState('');
  const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
  const [top, setTop] = useState('');
  const [done, setDone] = useState('');
  const [busy, setBusy] = useState(false);
  const lock = useRef(false);

  const submit = async () => {
    if (lock.current) return;
    const e: Partial<Record<string, string>> = {};
    if (!cur) e.current_password = t('Enter your current password.');
    if (pw.length < MIN) e.password = t('Use at least {n} characters.', { n: MIN });
    else if (pw === cur) e.password = t('Choose a password that is different from the current one.');
    if (again !== pw) e.password_confirmation = t('The two new passwords do not match.');
    setErrors(e); setTop(''); setDone('');
    if (Object.keys(e).length) return;
    lock.current = true; setBusy(true);
    try {
      const r = await api<{ changed: boolean; other_devices_signed_out: number }>('/account/password', {
        method: 'POST', body: { current_password: cur, password: pw, password_confirmation: again },
      });
      setCur(''); setPw(''); setAgain('');
      void cache.invalidateQueries({ queryKey: ['account', 'sessions'] });
      setDone(r.other_devices_signed_out === 0 ? t('Password changed. This phone stays signed in.')
        : r.other_devices_signed_out === 1 ? t('Password changed. 1 other device was signed out. This phone stays signed in.')
        : t('Password changed. {n} other devices were signed out. This phone stays signed in.', { n: r.other_devices_signed_out }));
    } catch (err) {
      const ae = err instanceof ApiError ? err : null;
      if (ae && (ae.status === 401 || ae.code === 'session_revoked')) { void signOut(); return; }
      if (ae?.field && ['current_password', 'password', 'password_confirmation'].includes(ae.field)) setErrors({ [ae.field]: ae.message });
      else setTop(ae?.message ?? t('Something went wrong. Try again.'));
      if (ae?.code === 'rate_limited') setTop(t('Too many wrong passwords. Wait a few minutes and try again.'));
    } finally { lock.current = false; setBusy(false); }
  };

  return (
    <Shell>
      {top ? <ErrorBox text={top} /> : null}
      {done ? <Ok text={done} /> : null}
      <Input label="Current password" value={cur} onChangeText={setCur} secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="current-password" textContentType="password" maxLength={200} error={errors.current_password} editable={!busy} />
      <Input label="New password" value={pw} onChangeText={setPw} secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="new-password" textContentType="newPassword" maxLength={200} error={errors.password} editable={!busy} />
      <Input label="New password again" value={again} onChangeText={setAgain} secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="new-password" textContentType="newPassword" maxLength={200} error={errors.password_confirmation} editable={!busy} />
      <Text style={ui.hint}>{t('At least {n} characters. Changing it signs out every other phone that uses this account. This phone stays signed in.', { n: MIN })}</Text>
      <Btn label="Change password" busy={busy} onPress={() => void submit()} />
    </Shell>
  );
}

export function EditProfileForm() {
  const t = useT();
  const { profile, refresh, signOut } = useAuth();
  const [name, setName] = useState(profile?.user.name ?? '');
  const [error, setError] = useState('');
  const [done, setDone] = useState('');
  const [busy, setBusy] = useState(false);
  const lock = useRef(false);

  const submit = async () => {
    if (lock.current) return;
    const n = name.trim().replace(/\s+/g, ' ');
    setDone('');
    if (n.length < 2) { setError(t('Enter your name.')); return; }
    setError('');
    lock.current = true; setBusy(true);
    try {
      await api('/account/profile', { method: 'PATCH', body: { name: n } });
      setName(n);
      await refresh().catch(() => {});
      setDone(t('Profile saved.'));
    } catch (err) {
      const ae = err instanceof ApiError ? err : null;
      if (ae && (ae.status === 401 || ae.code === 'session_revoked')) { void signOut(); return; }
      setError(ae?.message ?? t('Something went wrong. Try again.'));
    } finally { lock.current = false; setBusy(false); }
  };

  return (
    <Shell>
      {done ? <Ok text={done} /> : null}
      <Input label="Your name" value={name} onChangeText={(v) => { setName(v); setError(''); }} autoCapitalize="words" maxLength={120} error={error} editable={!busy} />
      <View style={{ gap: space.xs }}>
        <Text style={ui.label}>{t('Email')}</Text><Text style={s.fixed}>{profile?.user.email ?? '-'}</Text>
        <Text style={ui.label}>{t('Mobile')}</Text><Text style={s.fixed}>{profile?.user.mobile ?? '-'}</Text>
        <Text style={ui.hint}>{t('Email and mobile are what you sign in with, so they cannot be changed here. Contact support to change them.')}</Text>
      </View>
      <Btn label="Save" busy={busy} onPress={() => void submit()} />
    </Shell>
  );
}

const s = StyleSheet.create({
  row: { minHeight: touch, flexDirection: 'row', alignItems: 'center', gap: space.sm, borderTopWidth: 1, borderTopColor: color.line, paddingVertical: space.sm },
  rowLabel: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  chevron: { color: color.soft, fontSize: font.title },
  fieldError: { color: color.danger, fontSize: font.small, marginTop: space.xs },
  fixed: { color: color.ink, fontSize: font.body },
  ok: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.md },
  okText: { color: color.ok, fontSize: font.body, fontWeight: '600' },
});
