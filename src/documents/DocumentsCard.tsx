import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { api, ApiError } from '../api';
import { useAuth } from '../auth';
import { BtnContent } from '../BtnContent';
import { useT } from '../i18n';
import { Card } from '../loanDetail';
import { color, font, radius, space, touch } from '../theme';
import { LoanDetail } from '../types/loan';
import { DocRow, rowId, shareDocument } from './shareDocument';

/** Receipts and certificates for this loan: the server lists them, the phone makes the PDF and shares it. */
export function DocumentsCard({ detail }: { detail: LoanDetail }) {
  const loanId = detail.loan.id;
  const { signOut } = useAuth();
  const t = useT();
  const q = useQuery({
    queryKey: ['loan-documents', loanId],
    queryFn: () => api<{ documents: DocRow[] }>(`/loans/${loanId}/documents`),
  });
  const [busy, setBusy] = useState<string | null>(null);
  const [fail, setFail] = useState<{ doc: DocRow; error: Error } | null>(null);

  const listErr = q.error instanceof ApiError ? q.error : null;
  const shown: Error | null = fail?.error ?? listErr;
  const apiErr = shown instanceof ApiError ? shown : null;
  const offline = apiErr?.code === 'offline';
  useEffect(() => {
    if (apiErr && (apiErr.status === 401 || apiErr.code === 'session_revoked')) void signOut();
  }, [apiErr, signOut]);

  const open = async (doc: DocRow) => {
    if (busy) return;
    setBusy(rowId(doc)); setFail(null);
    try { await shareDocument(loanId, doc, `${doc.label} - ${detail.loan.number}`); }
    catch (e) { setFail({ doc, error: e instanceof Error ? e : new Error(t('Something went wrong. Try again.')) }); }
    finally { setBusy(null); }
  };

  const docs = q.data?.documents ?? [];
  const ready = docs.filter((d) => d.available);
  const later = docs.filter((d) => !d.available);
  const message = shown ? (offline ? t('You are offline. Connect to the internet to load or make documents.') : t(shown.message)) : null;

  return (
    <Card title="Documents">
      {q.isPending ? <ActivityIndicator color={color.cloth} accessibilityLabel={t('Loading documents')} /> : null}
      {message ? (
        <View style={[s.banner, offline ? s.bannerCalm : s.bannerError]} accessibilityRole="alert" accessibilityLiveRegion="polite">
          <Text style={[s.bannerText, { color: offline ? color.warn : color.danger }]}>{message}</Text>
          <Pressable onPress={() => (fail ? void open(fail.doc) : void q.refetch())} style={s.retry} accessibilityRole="button" accessibilityLabel={t('Retry')}>
            <BtnContent en="Retry" label={t('Retry')} tint={color.cloth} textStyle={s.link} />
          </Pressable>
        </View>
      ) : null}
      {ready.map((d) => {
        const working = busy === rowId(d);
        return (
          <Pressable key={rowId(d)} onPress={() => void open(d)} disabled={!!busy} style={({ pressed }) => [s.row, pressed && s.pressed]}
            accessibilityRole="button" accessibilityLabel={t('Share {name} as PDF', { name: d.label })} accessibilityState={{ busy: working, disabled: !!busy }}>
            <Text style={s.label}>{t(d.label)}</Text>
            {working ? <ActivityIndicator color={color.cloth} /> : <Text style={s.link}>PDF</Text>}
          </Pressable>
        );
      })}
      {later.map((d) => (
        <View key={rowId(d)} style={s.row} accessible accessibilityLabel={`${d.label}, ${t('not available')}${d.reason ? `: ${d.reason}` : ''}`}>
          <Text style={[s.label, s.muted]}>{t(d.label)}</Text>
          <Text style={s.mutedSmall}>{d.reason ? t(d.reason) : t('Not available')}</Text>
        </View>
      ))}
      {q.isSuccess && docs.length === 0 ? <Text style={s.mutedSmall}>{t('No documents for this loan.')}</Text> : null}
    </Card>
  );
}

const s = StyleSheet.create({
  row: { minHeight: touch, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: color.line },
  pressed: { opacity: 0.6 },
  label: { flex: 1, fontSize: font.body, color: color.ink },
  muted: { color: color.soft },
  mutedSmall: { fontSize: font.small, color: color.soft, flexShrink: 1, textAlign: 'right' },
  link: { fontWeight: '700', fontSize: font.body },
  banner: { borderRadius: radius.sm, padding: space.sm, marginBottom: space.sm, gap: space.xs },
  bannerError: { backgroundColor: color.dangerBg },
  bannerCalm: { backgroundColor: color.warnBg },
  bannerText: { fontSize: font.small },
  retry: { minHeight: touch, justifyContent: 'center', alignSelf: 'flex-start' },
});
