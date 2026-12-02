import { useState } from 'react';
import { Text, TextInput, View } from 'react-native';
import { Btn as SheetBtn, ErrorBox, Sheet, ss, WarnBox } from '../actions/SheetShell';
import { ApiError } from '../api';
import { useAuth } from '../auth';
import { useT } from '../i18n';
import { Btn, Card, ui } from './common';

/** "Delete my account": step 1 says what goes and what stays, step 2 asks for the password. On success the person is signed out and this phone's saved data is wiped. */
export function DeleteAccountCard() {
  const [open, setOpen] = useState(false);
  const t = useT();
  return (
    <Card title={t('Delete my account')}>
      <Text style={ui.hint}>{t('Removes your login and personal details from MyDhiranBook. Your shop keeps its loans and records.')}</Text>
      <Btn label={t('Delete my account')} ghost onPress={() => setOpen(true)} />
      {open ? <DeleteSheet onClose={() => setOpen(false)} /> : null}
    </Card>
  );
}

function DeleteSheet({ onClose }: { onClose: () => void }) {
  const { deleteAccount, signOut } = useAuth();
  const t = useT();
  const [step, setStep] = useState<1 | 2>(1);
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const submit = async () => {
    if (busy || password === '') return;
    setBusy(true);
    setError(null);
    try {
      await deleteAccount(password); // signs out and wipes local data; this screen goes away with the session
    } catch (e) {
      const err = e instanceof ApiError ? e : null;
      if (err && (err.status === 401 || err.code === 'session_revoked')) { void signOut(); return; }
      setError(err?.message ?? t('Something went wrong. Try again.'));
      setBusy(false);
    }
  };

  return (
    <Sheet title="Delete my account" sub={step === 1 ? 'Step 1 of 2' : 'Step 2 of 2'} pending={busy} onClose={onClose}>
      {step === 1 ? (
        <View style={ss.stack}>
          <WarnBox text={t('This cannot be undone. You will be signed out on every phone and your login, name, email and mobile number are removed.')} />
          <Text style={ss.body}>{t('Your shop keeps its loans, customers and records. If you are the only owner of your shop, contact support instead.')}</Text>
          <View style={ss.rowBtns}>
            <SheetBtn label="Cancel" kind="ghost" onPress={onClose} />
            <SheetBtn label="Continue" danger onPress={() => setStep(2)} />
          </View>
        </View>
      ) : (
        <View style={ss.stack}>
          <View>
            <Text style={ss.label}>{t('Enter your password to confirm')}</Text>
            <TextInput
              style={[ss.input, ss.inputSmall, error ? ss.inputBad : null]}
              value={password}
              onChangeText={setPassword}
              secureTextEntry
              autoCapitalize="none"
              autoCorrect={false}
              autoComplete="current-password"
              maxLength={200}
              editable={!busy}
              returnKeyType="go"
              onSubmitEditing={() => void submit()}
              placeholder={t('Your password')}
              placeholderTextColor="#a8a29e"
              accessibilityLabel={t('Your password')}
            />
          </View>
          {error ? <ErrorBox text={error} /> : null}
          <View style={ss.rowBtns}>
            <SheetBtn label="Cancel" kind="ghost" disabled={busy} onPress={onClose} />
            <SheetBtn label="Delete my account" danger busy={busy} disabled={busy || password === ''} onPress={() => void submit()} />
          </View>
        </View>
      )}
    </Sheet>
  );
}
