import { useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { useT } from '../i18n';
import { space } from '../theme';
import { Btn, Card, ErrorBox, ui } from './common';

/** Reports open only after the person re-enters their password (the server remembers it for an hour on this phone). The password is never stored or logged. */
export function UnlockCard({ onUnlocked }: { onUnlocked: () => void }) {
  const { signOut } = useAuth();
  const t = useT();
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const unlock = async () => {
    if (busy || password === '') return;
    setBusy(true);
    setError(null);
    try {
      await api('/reports/unlock', { method: 'POST', body: { password } });
      setPassword('');
      onUnlocked();
    } catch (e) {
      const err = e instanceof ApiError ? e : null;
      if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut();
      setError(err?.message ?? t('Something went wrong. Try again.'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <View style={s.wrap}>
      <Card title="Reports are locked">
        <Text style={ui.hint}>{t('Enter your password to open reports. They stay open for an hour on this phone.')}</Text>
        <TextInput
          style={[ui.input, error ? ui.inputBad : null]}
          value={password}
          onChangeText={setPassword}
          secureTextEntry
          autoCapitalize="none"
          autoCorrect={false}
          autoComplete="current-password"
          maxLength={200}
          editable={!busy}
          returnKeyType="go"
          onSubmitEditing={() => void unlock()}
          placeholder={t('Your password')}
          placeholderTextColor="#a8a29e"
          accessibilityLabel={t('Your password')}
        />
        {error ? <ErrorBox text={error} /> : null}
        <Btn label="Unlock reports" onPress={() => void unlock()} busy={busy} disabled={password === ''} />
      </Card>
    </View>
  );
}

const s = StyleSheet.create({ wrap: { padding: space.md } });
