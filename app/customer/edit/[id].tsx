import { useQuery } from '@tanstack/react-query';
import { useLocalSearchParams } from 'expo-router';
import { useEffect } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { api, ApiError } from '../../../src/api';
import { useAuth } from '../../../src/auth';
import { CustomerForm, EditCustomer, FormShell } from '../../../src/customers/CustomerForm';
import { useT } from '../../../src/i18n';
import { color, font, radius, space, touch } from '../../../src/theme';

export default function EditCustomer_() {
  const { id: rawId } = useLocalSearchParams<{ id: string }>();
  const id = Array.isArray(rawId) ? rawId[0] : rawId;
  const t = useT();
  return (
    <FormShell title="Edit customer">
      {id && /^\d+$/.test(id) ? <Loader id={id} /> : <Text style={s.message}>{t('This customer is no longer available.')}</Text>}
    </FormShell>
  );
}

function Loader({ id }: { id: string }) {
  const { signOut } = useAuth();
  const t = useT();
  // Always fresh: the form starts from what is saved right now.
  const q = useQuery({
    queryKey: ['customer-edit', id],
    queryFn: () => api<{ customer: EditCustomer }>(`/customers/${id}/edit`),
    gcTime: 0, staleTime: 0, retry: 0,
  });
  const err = q.error instanceof ApiError ? q.error : null;
  useEffect(() => { if (err && (err.status === 401 || err.code === 'session_revoked')) void signOut(); }, [err, signOut]);

  if (q.isPending) return <View style={s.center}><ActivityIndicator color={color.cloth} /></View>;
  if (!q.data) {
    const gone = err?.code === 'not_found';
    return (
      <View style={s.center}>
        <Text style={s.message} accessibilityRole="alert">{gone ? t('This customer is no longer available.') : err?.message ?? t('Something went wrong. Try again.')}</Text>
        {gone ? null : <Pressable style={s.retry} onPress={() => void q.refetch()} accessibilityRole="button" accessibilityLabel={t('Retry')}><Text style={s.retryText}>{t('Retry')}</Text></Pressable>}
      </View>
    );
  }
  return <CustomerForm mode="edit" customer={q.data.customer} />;
}

const s = StyleSheet.create({
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: space.lg, gap: space.md },
  message: { color: color.soft, fontSize: font.body, textAlign: 'center' },
  retry: { minHeight: touch, paddingHorizontal: space.lg, borderRadius: radius.md, backgroundColor: color.cloth, justifyContent: 'center' },
  retryText: { color: color.onCloth, fontSize: font.body, fontWeight: '600' },
});
