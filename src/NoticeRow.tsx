import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { memo } from 'react';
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

// Urgency shows as one small icon in a tinted circle; the row itself stays plain white.
const tones: Record<string, { fg: string; bg: string; icon: keyof typeof Ionicons.glyphMap }> = {
  danger: { fg: color.danger, bg: color.dangerBg, icon: 'alert-circle-outline' },
  warn: { fg: color.warn, bg: color.warnBg, icon: 'time-outline' },
  ok: { fg: color.ok, bg: color.okBg, icon: 'checkmark-circle-outline' },
  info: { fg: color.accent, bg: '#e3eaf7', icon: 'information-circle-outline' },
};
const neutral = { fg: color.soft, bg: '#ece7e1', icon: 'notifications-outline' as const };

function NoticeRowBase({ notice, onPress }: { notice: NoticeLine; onPress: (n: NoticeLine) => void }) {
  const t = useT();
  const tone = tones[notice.severity] ?? neutral;
  const tappable = notice.loans_query !== null;
  const content = (
    <>
      <View style={[s.icon, { backgroundColor: tone.bg }]}><Ionicons name={tone.icon} size={20} color={tone.fg} /></View>
      <View style={s.text}>
        <Text style={s.label}>{notice.label}</Text>
        {notice.hint ? <Text style={s.hint}>{notice.hint}</Text> : null}
        {tappable ? null : <Text style={s.note}>{t('Open the website to review')}</Text>}
      </View>
      {tappable ? <Text style={s.chevron} accessible={false}>›</Text> : null}
    </>
  );
  const style = [s.row];
  return tappable ? (
    <Pressable style={({ pressed }) => [...style, pressed && s.pressed]} onPress={() => onPress(notice)} accessibilityRole="button" accessibilityLabel={`${notice.label}. ${t('Show these loans')}`}>
      {content}
    </Pressable>
  ) : (
    <View style={style} accessible accessibilityLabel={`${notice.label}. ${t('Open the website to review')}`}>{content}</View>
  );
}

export const NoticeRow = memo(NoticeRowBase);

const s = StyleSheet.create({
  row: { minHeight: touch, flexDirection: 'row', alignItems: 'center', backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, paddingHorizontal: space.md },
  pressed: { opacity: 0.7 },
  icon: { width: 38, height: 38, borderRadius: 19, alignItems: 'center', justifyContent: 'center' },
  text: { flex: 1, paddingVertical: space.md, paddingLeft: space.md, gap: space.xs },
  label: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  hint: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  note: { color: color.soft, fontSize: font.small, fontStyle: 'italic' },
  chevron: { color: color.soft, fontSize: font.title, paddingLeft: space.sm },
});
