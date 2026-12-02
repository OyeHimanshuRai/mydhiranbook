import { ReactNode } from 'react';
import { ActivityIndicator, KeyboardAvoidingView, Modal, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { BtnContent } from '../BtnContent';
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

/** Bottom sheet frame shared by the action sheets. Mount it only while open, so every open gets fresh state and a fresh idempotency key. */
export function Sheet({ title, sub, pending, onClose, children }: { title: string; sub?: string; pending: boolean; onClose: () => void; children: ReactNode }) {
  const insets = useSafeAreaInsets();
  const t = useT();
  const { height } = useWindowDimensions();
  const close = () => { if (!pending) onClose(); };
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
            <Pressable style={ss.x} onPress={close} disabled={pending} accessibilityRole="button" accessibilityLabel={t('Close')}><Text style={ss.xText}>✕</Text></Pressable>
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

export function MethodChips({ method, onChange, error }: { method: PaymentMethod; onChange: (m: PaymentMethod) => void; error?: string | null }) {
  const t = useT();
  return (
    <View>
      <Text style={ss.label}>{t('Payment method')}</Text>
      <View style={ss.chips} accessibilityRole="radiogroup">
        {METHODS.map((o) => {
          const on = o.key === method;
          return (
            <Pressable key={o.key} style={[ss.chip, on && ss.chipOn]} onPress={() => onChange(o.key)} accessibilityRole="radio" accessibilityState={{ selected: on }} accessibilityLabel={t(o.label)}>
              <Text style={[ss.chipText, on && ss.chipTextOn]}>{t(o.label)}</Text>
            </Pressable>
          );
        })}
      </View>
      {error ? <Text style={ss.fieldErr} accessibilityRole="alert">{error}</Text> : null}
    </View>
  );
}

export const ss = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet: { backgroundColor: color.card, borderTopLeftRadius: radius.lg, borderTopRightRadius: radius.lg, paddingHorizontal: space.md, paddingTop: space.md },
  head: { flexDirection: 'row', alignItems: 'center', gap: space.sm, marginBottom: space.md },
  title: { color: color.ink, fontSize: font.title, fontWeight: '700' },
  x: { width: touch, height: touch, alignItems: 'center', justifyContent: 'center' },
  xText: { color: color.soft, fontSize: 20 },
  stack: { gap: space.md },
  line: { flexDirection: 'row', justifyContent: 'space-between', gap: space.md },
  lineVal: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  muted: { color: color.soft, fontSize: font.small, lineHeight: 19 },
  body: { color: color.ink, fontSize: font.body, lineHeight: 23 },
  label: { color: color.soft, fontSize: font.small, fontWeight: '600', marginBottom: space.xs },
  input: { minHeight: touch, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, paddingHorizontal: space.md, fontSize: font.title, color: color.ink, backgroundColor: color.paper },
  inputSmall: { fontSize: font.body },
  inputBad: { borderColor: color.danger },
  fieldErr: { color: color.danger, fontSize: font.small, marginTop: space.xs },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  chip: { minHeight: touch, paddingHorizontal: space.md, borderRadius: 999, borderWidth: 1, borderColor: color.line, backgroundColor: color.paper, justifyContent: 'center' },
  chipOn: { backgroundColor: color.cloth, borderColor: color.cloth },
  chipText: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  chipTextOn: { color: color.onCloth },
  confirm: { color: color.ink, fontSize: font.body, fontWeight: '700', lineHeight: 23 },
  warnBox: { backgroundColor: color.warnBg, borderRadius: radius.md, padding: space.md },
  warnText: { color: color.warn, fontSize: font.body, fontWeight: '600', lineHeight: 23 },
  errBox: { backgroundColor: color.dangerBg, borderRadius: radius.md, padding: space.md },
  errText: { color: color.danger, fontSize: font.body, fontWeight: '600' },
  okBox: { backgroundColor: color.okBg, borderRadius: radius.md, padding: space.md, gap: space.xs },
  okTitle: { color: color.ok, fontSize: font.title, fontWeight: '700' },
  okText: { color: color.ok, fontSize: font.body },
  rowBtns: { flexDirection: 'row', gap: space.sm },
  btn: { flex: 1, minHeight: touch, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center', paddingHorizontal: space.md },
  btnSolid: { backgroundColor: color.cloth },
  btnDanger: { backgroundColor: color.danger },
  btnGhost: { backgroundColor: color.card, borderWidth: 1, borderColor: color.cloth },
  btnOff: { opacity: 0.5 },
  btnText: { color: color.onCloth, fontSize: font.body, fontWeight: '700' },
  pick: { minHeight: touch, borderWidth: 1, borderColor: color.line, borderRadius: radius.md, padding: space.sm, backgroundColor: color.paper, gap: 2, justifyContent: 'center' },
  pickOn: { borderColor: color.cloth, backgroundColor: color.card, borderWidth: 2 },
});
