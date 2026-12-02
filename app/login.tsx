import { useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError } from '../src/api';
import { useAuth } from '../src/auth';
import { useT } from '../src/i18n';
import { color, font, radius, space } from '../src/theme';

export default function Login() {
  const { signIn } = useAuth();
  const t = useT();
  const insets = useSafeAreaInsets();
  const [identity, setIdentity] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async () => {
    if (busy) return;
    setBusy(true); setError(null);
    try { await signIn(identity.trim(), password); }
    catch (e) { setError(e instanceof ApiError ? e.message : t('Could not sign in. Try again.')); }
    finally { setBusy(false); }
  };

  return (
    <KeyboardAvoidingView style={s.page} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={[s.hero, { paddingTop: insets.top + space.xl }]}>
        <Text style={s.mark}>mdb.</Text>
        <Text style={s.title}>MyDhiranBook</Text>
        <Text style={s.sub}>{t('Your pledge book, in your pocket.')}</Text>
      </View>
      <View style={s.card}>
        <Text style={s.label}>{t('Email or mobile number')}</Text>
        <TextInput style={s.input} value={identity} onChangeText={setIdentity} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" textContentType="username" placeholder={t('you@shop.com or 98xxxxxx10')} placeholderTextColor="#a8a29e" />
        <Text style={s.label}>{t('Password')}</Text>
        <TextInput style={s.input} value={password} onChangeText={setPassword} secureTextEntry textContentType="password" placeholder={t('Your password')} placeholderTextColor="#a8a29e" onSubmitEditing={submit} />
        {error ? <Text style={s.error} accessibilityRole="alert">{error}</Text> : null}
        <Pressable style={({ pressed }) => [s.button, (pressed || busy) && { opacity: 0.85 }]} onPress={submit} disabled={busy || !identity || !password} accessibilityRole="button">
          {busy ? <ActivityIndicator color="#fff" /> : <Text style={s.buttonText}>{t('Sign in')}</Text>}
        </Pressable>
      </View>
    </KeyboardAvoidingView>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.cloth },
  hero: { paddingHorizontal: space.lg, paddingBottom: space.xl },
  mark: { color: color.onCloth, fontSize: font.big, fontWeight: '700', letterSpacing: -1 },
  title: { color: color.onCloth, fontSize: 34, fontWeight: '600', marginTop: space.lg, letterSpacing: -0.5 },
  sub: { color: color.onClothSoft, fontSize: font.body, marginTop: space.sm },
  card: { flex: 1, backgroundColor: color.paper, borderTopLeftRadius: radius.lg * 1.5, borderTopRightRadius: radius.lg * 1.5, padding: space.lg, gap: space.sm },
  label: { color: color.soft, fontSize: font.small, fontWeight: '500', marginTop: space.sm },
  input: { backgroundColor: color.card, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, paddingVertical: 14, fontSize: font.body, color: color.ink },
  error: { color: color.danger, backgroundColor: color.dangerBg, padding: space.md, borderRadius: radius.md, fontSize: font.small },
  button: { backgroundColor: color.cloth, borderRadius: radius.md, paddingVertical: 16, alignItems: 'center', marginTop: space.md, minHeight: 52, justifyContent: 'center' },
  buttonText: { color: '#fff', fontSize: font.body, fontWeight: '600' },
});
