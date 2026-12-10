import { Ionicons } from '@expo/vector-icons';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from '../../src/api';
import { useT } from '../../src/i18n';
import { asApiError, QueryBody, retryOnce, Screen, ui } from '../../src/more/common';
import { ReportInfo, ReportKey } from '../../src/more/types';
import { UnlockCard } from '../../src/more/UnlockCard';
import { color, font, radius, space, touch } from '../../src/theme';

// The icon, its two colours and the line under the name, as on the web's reports page.
const LOOK: Record<ReportKey, { icon: keyof typeof Ionicons.glyphMap; tint: string; ink: string; about: string }> = {
  active: { icon: 'checkmark-circle-outline', tint: '#d1fae5', ink: '#047857', about: 'All currently active pledge loans with principal, outstanding, and maturity details.' },
  overdue: { icon: 'time-outline', tint: '#ffe4e6', ink: '#be123c', about: 'Loans past maturity date, with days overdue.' },
  interest: { icon: 'calculator-outline', tint: '#eef1f7', ink: '#1a2a4a', about: 'Interest received within the selected date range, broken down by loan.' },
  forfeiture: { icon: 'warning-outline', tint: '#fee2e2', ink: '#b91c1c', about: 'Forfeited loans with the amount written off.' },
  cashbook: { icon: 'book-outline', tint: '#e0f2fe', ink: '#0369a1', about: 'All loan disbursements and collections within the period.' },
  profitability: { icon: 'trending-up-outline', tint: '#ede9fe', ink: '#6d28d9', about: 'Interest income, processing fees, and net profit from pledge loan operations.' },
};

export default function Reports() {
  const router = useRouter();
  const cache = useQueryClient();
  const t = useT();
  const q = useQuery({ queryKey: ['reports', 'list'], queryFn: () => api<{ reports: ReportInfo[] }>('/reports'), retry: retryOnce });
  const locked = asApiError(q.error)?.code === 'report_locked';

  return (
    <Screen title="Reports">
      {locked ? <UnlockCard onUnlocked={() => void cache.invalidateQueries({ queryKey: ['reports'] })} /> : (
        <ScrollView contentContainerStyle={ui.body}>
          <QueryBody q={q}>{(d) => (
            <>
              {d.reports.map((r) => {
                const look = LOOK[r.key as ReportKey];
                return (
                  <Pressable key={r.key} style={({ pressed }) => [s.row, pressed && { backgroundColor: color.paper }]} onPress={() => router.push(`/reports/${r.key}`)} accessibilityRole="button" accessibilityLabel={`${t(r.label)}. ${look ? t(look.about) : ''}`}>
                    {look ? <View style={[s.icon, { backgroundColor: look.tint }]}><Ionicons name={look.icon} size={22} color={look.ink} /></View> : null}
                    <View style={s.words}>
                      <Text style={s.name}>{t(r.label)}</Text>
                      {look ? <Text style={s.about}>{t(look.about)}</Text> : null}
                    </View>
                    <Text style={s.go}>›</Text>
                  </Pressable>
                );
              })}
            </>
          )}</QueryBody>
        </ScrollView>
      )}
    </Screen>
  );
}

const s = StyleSheet.create({
  row: { minHeight: touch + space.md, flexDirection: 'row', alignItems: 'center', gap: space.md, backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md },
  icon: { width: 44, height: 44, borderRadius: radius.md, alignItems: 'center', justifyContent: 'center' },
  words: { flex: 1, gap: 2 },
  name: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  about: { color: color.soft, fontSize: font.small },
  go: { color: color.soft, fontSize: font.title },
});
