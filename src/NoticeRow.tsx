import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useCallback } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { api } from './api';
import { useAuth } from './auth';
import { useT } from './i18n';
import { color, font, radius, space, touch } from './theme';
import { NoticeLine, NoticesResponse } from './types/notice';

export const NOTICES_KEY = ['notices'] as const;
export const fetchNotices = () => api<NoticesResponse>('/notices');

/** Current notice total from the shared ['notices'] query (for a tab badge); undefined until loaded or when access is not ok. */
export function useNoticeCount(): number | undefined {
  const { profile } = useAuth();
  const q = useQuery({ queryKey: NOTICES_KEY, queryFn: fetchNotices, enabled: profile?.access === 'ok' });
  return q.data?.total;
}

/** Opens the Loans list filtered to exactly the loans a notice counted. */
export function useOpenNotice() {
  const router = useRouter();
  return useCallback((n: NoticeLine) => {
    if (!n.loans_query) return;
    const params: Record<string, string> = {};
    for (const [k, v] of Object.entries(n.loans_query)) params[k] = String(v);
    router.push({ pathname: '/loans', params });
  }, [router]);
}

// The list is grouped by urgency: the group heading carries the colour and icon, each row is one line with its count.
const GROUPS: { severity: string; heading: string; icon: keyof typeof Ionicons.glyphMap; tint: string }[] = [
  { severity: 'danger', heading: 'Act now', icon: 'alert-circle-outline', tint: color.danger },
  { severity: 'warn', heading: 'Soon', icon: 'time-outline', tint: color.warn },
  { severity: 'info', heading: 'Coming up', icon: 'information-circle-outline', tint: color.accent },
];

export function NoticeGroups({ lines, onPress }: { lines: NoticeLine[]; onPress: (n: NoticeLine) => void }) {
  const t = useT();
  // A severity this app does not know yet is listed with the last group rather than lost.
  const known = GROUPS.map((g) => g.severity);
  return (
    <>
      {GROUPS.map((g, i) => {
        const rows = lines.filter((n) => n.severity === g.severity || (i === GROUPS.length - 1 && !known.includes(n.severity)));
        if (!rows.length) return null;
        return (
          <View key={g.severity} style={s.group}>
            <View style={s.head}>
              <Ionicons name={g.icon} size={18} color={g.tint} />
              <Text style={s.heading} accessibilityRole="header">{t(g.heading)}</Text>
            </View>
            <View style={s.card}>
              {rows.map((n, j) => <Row key={n.key} notice={n} first={j === 0} onPress={onPress} />)}
            </View>
          </View>
        );
      })}
    </>
  );
}

function Row({ notice, first, onPress }: { notice: NoticeLine; first: boolean; onPress: (n: NoticeLine) => void }) {
  const t = useT();
  const tappable = notice.loans_query !== null;
  const content = (
    <>
      <View style={s.text}>
        <Text style={s.label}>{notice.title}</Text>
        {tappable ? null : <Text style={s.hint}>{notice.hint}</Text>}
      </View>
      {tappable ? <Text style={s.count}>{notice.count}</Text> : null}
      {tappable ? <Ionicons name="chevron-forward" size={18} color={color.soft} /> : null}
    </>
  );
  return tappable ? (
    <Pressable style={({ pressed }) => [s.row, !first && s.line, pressed && s.pressed]} onPress={() => onPress(notice)} accessibilityRole="button" accessibilityLabel={`${notice.label}. ${t('Show these loans')}`}>
      {content}
    </Pressable>
  ) : (
    <View style={[s.row, !first && s.line]} accessible accessibilityLabel={`${notice.label}. ${notice.hint}`}>{content}</View>
  );
}

const s = StyleSheet.create({
  group: { gap: space.sm },
  head: { flexDirection: 'row', alignItems: 'center', gap: space.xs + 2, paddingHorizontal: space.xs },
  heading: { color: color.soft, fontSize: font.small, fontWeight: '600' },
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, overflow: 'hidden' },
  row: { minHeight: touch + 8, flexDirection: 'row', alignItems: 'center', gap: space.md, paddingHorizontal: space.md, paddingVertical: space.sm },
  line: { borderTopWidth: 1, borderTopColor: color.line },
  pressed: { opacity: 0.7 },
  text: { flex: 1, gap: space.xs },
  label: { color: color.ink, fontSize: font.body, fontWeight: '500' },
  hint: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  count: { color: color.ink, fontSize: font.title, fontWeight: '600', fontVariant: ['tabular-nums'] },
});
