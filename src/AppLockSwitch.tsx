import { useState } from 'react';
import { StyleSheet, Switch, Text, View } from 'react-native';
import { useAppLock } from './appLock';
import { useT } from './i18n';
import { color, font, radius, space, touch } from './theme';

/** More tab: turn the fingerprint / face / PIN lock on or off. Stays off, with the reason shown, when the phone cannot do it. */
export function AppLockSwitch() {
  const { enabled, setEnabled } = useAppLock();
  const t = useT();
  const [note, setNote] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const toggle = async (on: boolean) => {
    if (busy) return;
    setBusy(true);
    setNote(await setEnabled(on));
    setBusy(false);
  };
  return (
    <View style={s.card}>
      <View style={s.row}>
        <View style={s.text}>
          <Text style={s.label}>{t('App lock')}</Text>
          <Text style={s.hint}>{t('Ask for fingerprint, face or phone PIN when you come back after a minute away.')}</Text>
        </View>
        <Switch value={enabled} onValueChange={toggle} disabled={busy} trackColor={{ true: color.cloth }} accessibilityLabel={t('App lock')} />
      </View>
      {note ? <Text style={s.note} accessibilityRole="alert">{note}</Text> : null}
    </View>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
  row: { minHeight: touch, flexDirection: 'row', alignItems: 'center', gap: space.md },
  text: { flex: 1, gap: space.xs },
  label: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  hint: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  note: { color: color.danger, fontSize: font.small },
});
