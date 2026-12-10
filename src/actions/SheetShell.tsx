import { ReactNode, useEffect, useState } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { BtnContent } from '../BtnContent';
import { Dropdown } from '../Dropdown';
import { useT } from '../i18n';
import { color, font, radius, space, touch } from '../theme';
import { METHODS, PaymentMethod } from '../payments/types';

export const AMOUNT_RE = /^\d+(\.\d{1,2})?$/;

/** Keep digits and one dot, max 2 decimals, max 11 chars. */
export function sanitize(t: string) {
  let v = t.replace(/[^0-9.]/g, '');
  const i = v.indexOf('.');
  if (i >= 0) v = v.slice(0, i + 1) + v.slice(i + 1).replace(/\./g, '').slice(0, 2);
  return v.slice(0, 11);
}

/** Display only: the typed text as en-IN rupees (12,34,567.50). No number maths. */
export function inr(text: string) {
  const [i = '0', d = ''] = text.split('.');
  const int = i.replace(/^0+(?=\d)/, '');
  const rest = int.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');
  return `₹${rest ? `${rest},` : ''}${int.slice(-3)}.${`${d}00`.slice(0, 2)}`;
}

/** A Confirm that appears under the finger that just pressed Review stays dead for a moment, so a double tap cannot pass the check. */
export function useArmed(shown: boolean) {
  const [armed, setArmed] = useState(false);
  useEffect(() => {
    setArmed(false);
    if (!shown) return;
    const id = setTimeout(() => setArmed(true), 600);
    return () => clearTimeout(id);
  }, [shown]);
  return armed;
}

/** Bottom sheet frame shared by the action sheets. Mount it only while open, so every open gets fresh state and a fresh idempotency key. */
export function Sheet({ title, sub, pending, locked, onClose, children }: { title: string; sub?: string; pending: boolean; locked?: boolean; onClose: () => void; children: ReactNode }) {
  const insets = useSafeAreaInsets();
  const t = useT();
  const { height } = useWindowDimensions();
  // While the outcome is unknown the sheet holds the retry key: a stray tap or Back must not throw it away (the body's own buttons leave).
  const close = () => { if (!pending && !locked) onClose(); };
  return (
    <Modal visible transparent animationType="slide" onRequestClose={close} statusBarTranslucent>
      <KeyboardAvoidingView style={ss.backdrop} behavior="padding">
        <Pressable style={StyleSheet.absoluteFill} onPress={close} accessibilityRole="button" accessibilityLabel={t('Close')} />
        <View style={[ss.sheet, { maxHeight: height * 0.92, paddingBottom: insets.bottom + space.md }]} accessibilityViewIsModal>
          <View style={ss.head}>
            <View style={{ flex: 1 }}>
              <Text style={ss.title} accessibilityRole="header">{t(title)}</Text>
              {sub ? <Text style={ss.muted}>{t(sub)}</Text> : null}
            </View>
            <Pressable style={ss.x} onPress={close} disabled={pending || locked} accessibilityRole="button" accessibilityLabel={t('Close')}><Text style={[ss.xText, locked && { opacity: 0.3 }]}>✕</Text></Pressable>
          </View>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: space.sm }}>{children}</ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

export function Line({ label, value }: { label: string; value: string }) {
  const t = useT();
  return (
    <View style={ss.line} accessible accessibilityLabel={`${t(label)}: ${value}`}>
      <Text style={ss.muted}>{t(label)}</Text>
      <Text style={ss.lineVal}>{value}</Text>
    </View>
  );
}

export function ErrorBox({ text }: { text: string }) {
  const t = useT();
  return <View style={ss.errBox} accessibilityRole="alert" accessibilityLiveRegion="assertive"><Text style={ss.errText}>{t(text)}</Text></View>;
}

export function WarnBox({ text }: { text: string }) {
  const t = useT();
  return <View style={ss.warnBox} accessibilityRole="alert" accessibilityLiveRegion="assertive"><Text style={ss.warnText}>{t(text)}</Text></View>;
}

export function OkBox({ title, lines }: { title: string; lines: (string | null | undefined)[] }) {
  const t = useT();
  return (
    <View style={ss.okBox} accessibilityRole="alert" accessibilityLiveRegion="polite">
      <Text style={ss.okTitle}>{'✓ '}{t(title)}</Text>
      {lines.filter(Boolean).map((l) => <Text key={l} style={ss.okText}>{t(l as string)}</Text>)}
    </View>
  );
}

export function Btn({ label: en, onPress, disabled, busy, kind = 'solid', danger }: { label: string; onPress: () => void; disabled?: boolean; busy?: boolean; kind?: 'solid' | 'ghost'; danger?: boolean }) {
  const label = useT()(en);
  const ghost = kind === 'ghost';
  return (
    <Pressable
      style={({ pressed }) => [ss.btn, ghost ? ss.btnGhost : danger ? ss.btnDanger : ss.btnSolid, disabled && ss.btnOff, pressed && !disabled && { opacity: 0.8 }]}
      onPress={onPress}
      disabled={disabled}
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityState={{ disabled: !!disabled, busy: !!busy }}
    >
      {busy ? <ActivityIndicator color={color.onCloth} /> : <BtnContent en={en} label={label} tint={ghost ? color.cloth : color.onCloth} textStyle={ss.btnText} />}
    </Pressable>
  );
}

/** Payment method as a dropdown (Cash / UPI / Card / Bank transfer). Name kept so Renew and Release need no change. */
export function MethodChips({ method, onChange, error }: { method: PaymentMethod; onChange: (m: PaymentMethod) => void; error?: string | null }) {
  return <Dropdown label="Payment method" options={METHODS.map((o) => ({ value: o.key, label: o.label }))} value={method} onChange={(v) => onChange(v as PaymentMethod)} error={error} />;
}

export const ss = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: color.card, borderTopLeftRadius: radius.lg, borderTopRightRadius: radius.lg, paddingHorizontal: space.md, paddingTop: space.md },
  head: { flexDirection: 'row', alignItems: 'center', gap: space.sm, marginBottom: space.md },
  title: { color: color.ink, fontSize: font.title, fontWeight: '600' },
  x: { width: touch, height: touch, alignItems: 'center', justifyContent: 'center' },
  xText: { color: color.soft, fontSize: 20 },
  stack: { gap: space.md },
  line: { flexDirection: 'row', justifyContent: 'space-between', gap: space.md },
  lineVal: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  muted: { color: color.soft, fontSize: font.small, lineHeight: 19 },
  body: { color: color.ink, fontSize: font.body, lineHeight: 23 },
  label: { color: color.soft, fontSize: font.small, fontWeight: '500', marginBottom: space.xs },
  input: { minHeight: touch, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, fontSize: font.title, color: color.ink, backgroundColor: color.paper },
  inputSmall: { fontSize: font.body },
  inputBad: { borderColor: color.danger },
  fieldErr: { color: color.danger, fontSize: font.small, marginTop: space.xs },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  chip: { minHeight: touch, paddingHorizontal: space.md, borderRadius: 999, borderWidth: 1, borderColor: color.line, backgroundColor: color.paper, justifyContent: 'center' },
  chipOn: { backgroundColor: color.cloth, borderColor: color.cloth },
  chipText: { color: color.ink, fontSize: font.body, fontWeight: '500' },
  chipTextOn: { color: color.onCloth },
  confirm: { color: color.ink, fontSize: font.body, fontWeight: '600', lineHeight: 23 },
  warnBox: { backgroundColor: color.warnBg, borderRadius: radius.md, padding: space.md },
  warnText: { color: color.warn, fontSize: font.body, fontWeight: '500', lineHeight: 23 },
  errBox: { backgroundColor: color.dangerBg, borderRadius: radius.md, padding: space.md },
  errText: { color: color.danger, fontSize: font.body, fontWeight: '500' },
  okBox: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.md, gap: space.xs },
  okTitle: { color: color.ok, fontSize: font.title, fontWeight: '600' },
  okText: { color: color.ok, fontSize: font.body },
  rowBtns: { flexDirection: 'row', gap: space.sm },
  btn: { flex: 1, minHeight: touch, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center', paddingHorizontal: space.md },
  btnSolid: { backgroundColor: color.cloth },
  btnDanger: { backgroundColor: color.danger },
  btnGhost: { backgroundColor: color.card, borderWidth: 1, borderColor: color.cloth },
  btnOff: { opacity: 0.5 },
  btnText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
  pick: { minHeight: touch, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, padding: space.sm, backgroundColor: color.paper, gap: 2, justifyContent: 'center' },
  pickOn: { borderColor: color.cloth, backgroundColor: color.card, borderWidth: 2 },
});
