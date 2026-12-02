import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text } from 'react-native';
import { api } from '../../src/api';
import { useT } from '../../src/i18n';
import { asApiError, QueryBody, retryOnce, Screen, ui } from '../../src/more/common';
import { ReportInfo } from '../../src/more/types';
import { UnlockCard } from '../../src/more/UnlockCard';
import { color, font, radius, space, touch } from '../../src/theme';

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
              {d.reports.map((r) => (
                <Pressable key={r.key} style={s.row} onPress={() => router.push(`/reports/${r.key}`)} accessibilityRole="button" accessibilityLabel={r.label}>
                  <Text style={s.name}>{r.label}</Text>
                  <Text style={s.go}>›</Text>
                </Pressable>
              ))}
              <Text style={ui.hint}>{t('Open a report, then tap Share to send it as a PDF or CSV.')}</Text>
            </>
          )}</QueryBody>
        </ScrollView>
      )}
    </Screen>
  );
}

const s = StyleSheet.create({
  row: { minHeight: touch + space.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, paddingHorizontal: space.md },
  name: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  go: { color: color.soft, fontSize: font.title },
});
