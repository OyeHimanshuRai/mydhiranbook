import { Ionicons } from '@expo/vector-icons';
import { useRef, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, TextInput, type TextInputInstance, useWindowDimensions, View } from 'react-native';
import { KeyboardSpace } from '../src/KeyboardSpace';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { ApiError } from '../src/api';
import { useAuth } from '../src/auth';
import { useT } from '../src/i18n';
import { color, display, font, placeholder, radius, space, touch } from '../src/theme';

const FORM_WIDTH = 440; // tablets: the form stays phone-width in the middle instead of stretching edge to edge
const MAX_SCALE = 1.3; // follows the phone's text size up to 1.3x, like the rest of the app

export default function Login() {
  const { signIn } = useAuth();
  const t = useT();
  const insets = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const narrow = width < 360; // small phones (iPhone SE, 5" Android): smaller title, tighter hero
  const passwordRef = useRef<TextInputInstance>(null);
  const [identity, setIdentity] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const ready = !!identity.trim() && !!password;

  const submit = async () => {
    if (busy || !ready) return;
    setBusy(true); setError(null);
    try { await signIn(identity.trim(), password); }
    catch (e) { setError(e instanceof ApiError ? e.message : t('Could not sign in. Try again.')); }
    finally { setBusy(false); }
  };

  return (
    <KeyboardSpace style={s.page}>
      {/* Scrolls so the button and any error stay reachable on small phones with the keyboard open or large system text. */}
      <ScrollView
        style={s.page}
        contentContainerStyle={s.scroll}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode="on-drag"
        bounces={false}
      >
        <View style={[s.hero, { paddingTop: insets.top + (narrow ? space.lg : space.xl), paddingBottom: narrow ? space.lg : space.xl }]}>
          <View style={s.column}>
            <Text style={s.mark} maxFontSizeMultiplier={MAX_SCALE}>mdb.</Text>
            <Text style={[s.title, narrow && s.titleNarrow]} maxFontSizeMultiplier={1.2} accessibilityRole="header">MyDhiranBook</Text>
            <Text style={s.sub} maxFontSizeMultiplier={MAX_SCALE}>{t('Your pledge book, in your pocket.')}</Text>
          </View>
        </View>
        <View style={[s.card, { paddingBottom: Math.max(insets.bottom, space.lg) }]}>
          <View style={[s.column, s.form]}>
            <Text style={s.label} maxFontSizeMultiplier={MAX_SCALE}>{t('Email or mobile number')}</Text>
            <TextInput
              style={s.input}
              value={identity}
              onChangeText={setIdentity}
              autoCapitalize="none"
              autoCorrect={false}
              keyboardType="email-address"
              textContentType="username"
              autoComplete="username"
              returnKeyType="next"
              submitBehavior="submit"
              onSubmitEditing={() => passwordRef.current?.focus()}
              placeholder={t('you@shop.com or 98xxxxxx10')}
              placeholderTextColor={placeholder}
              maxFontSizeMultiplier={MAX_SCALE}
              accessibilityLabel={t('Email or mobile number')}
            />
            <Text style={s.label} maxFontSizeMultiplier={MAX_SCALE}>{t('Password')}</Text>
            <View style={s.passwordWrap}>
              <TextInput
                ref={passwordRef}
                style={[s.input, s.passwordInput]}
                value={password}
                onChangeText={setPassword}
                secureTextEntry={!showPassword}
                autoCapitalize="none"
                autoCorrect={false}
                textContentType="password"
                autoComplete="current-password"
                returnKeyType="go"
                onSubmitEditing={submit}
                placeholder={t('Your password')}
                placeholderTextColor={placeholder}
                maxFontSizeMultiplier={MAX_SCALE}
                accessibilityLabel={t('Password')}
              />
              <Pressable
                style={s.eye}
                onPress={() => setShowPassword((v) => !v)}
                hitSlop={4}
                accessibilityRole="button"
                accessibilityLabel={showPassword ? t('Hide password') : t('Show password')}
              >
                <Ionicons name={showPassword ? 'eye-off-outline' : 'eye-outline'} size={22} color={color.soft} />
              </Pressable>
            </View>
            {error ? <Text style={s.error} accessibilityRole="alert" maxFontSizeMultiplier={MAX_SCALE}>{error}</Text> : null}
            <Pressable
              style={({ pressed }) => [s.button, !ready && !busy && s.buttonOff, (pressed || busy) && { opacity: 0.85 }]}
              onPress={submit}
              disabled={busy || !ready}
              accessibilityRole="button"
              accessibilityState={{ disabled: busy || !ready, busy }}
            >
              {busy ? <ActivityIndicator color="#fff" /> : <Text style={s.buttonText} maxFontSizeMultiplier={MAX_SCALE}>{t('Sign in')}</Text>}
            </Pressable>
          </View>
        </View>
      </ScrollView>
    </KeyboardSpace>
  );
}

const s = StyleSheet.create({
  page: { flex: 1, backgroundColor: color.cloth },
  scroll: { flexGrow: 1 },
  column: { width: '100%', maxWidth: FORM_WIDTH, alignSelf: 'center' },
  hero: { paddingHorizontal: space.lg },
  mark: { color: color.onCloth, fontSize: font.big, fontWeight: '700', letterSpacing: -1 },
  title: { color: color.onCloth, fontSize: display, lineHeight: display + 8, fontWeight: '600', marginTop: space.lg, letterSpacing: -0.5 },
  titleNarrow: { fontSize: display - 6, lineHeight: display + 2, marginTop: space.md },
  sub: { color: color.onClothSoft, fontSize: font.body, lineHeight: 22, marginTop: space.sm },
  card: { flexGrow: 1, backgroundColor: color.paper, borderTopLeftRadius: radius.lg * 1.5, borderTopRightRadius: radius.lg * 1.5, paddingHorizontal: space.lg, paddingTop: space.lg },
  form: { gap: space.sm },
  label: { color: color.soft, fontSize: font.small, lineHeight: 18, fontWeight: '500', marginTop: space.sm },
  input: { backgroundColor: color.card, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, paddingVertical: 14, minHeight: 52, fontSize: font.body, color: color.ink },
  passwordWrap: { justifyContent: 'center' },
  passwordInput: { paddingRight: touch + space.sm },
  eye: { position: 'absolute', right: 4, width: touch, height: touch, alignItems: 'center', justifyContent: 'center', borderRadius: radius.md },
  error: { color: color.danger, backgroundColor: color.dangerBg, padding: space.md, borderRadius: radius.md, fontSize: font.small, lineHeight: 20 },
  button: { backgroundColor: color.cloth, borderRadius: radius.md, paddingVertical: 16, paddingHorizontal: space.md, alignItems: 'center', marginTop: space.md, minHeight: 52, justifyContent: 'center' },
  buttonOff: { opacity: 0.5 },
  buttonText: { color: '#fff', fontSize: font.body, fontWeight: '600' },
});
