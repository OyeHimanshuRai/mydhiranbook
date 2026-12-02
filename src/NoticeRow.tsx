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

const tones: Record<string, { bar: string; bg: string }> = {
  danger: { bar: color.danger, bg: color.dangerBg },
  warn: { bar: color.warn, bg: color.warnBg },
  ok: { bar: color.ok, bg: color.okBg },
  info: { bar: color.accent, bg: color.card },
};
const neutral = { bar: color.line, bg: color.card };

function NoticeRowBase({ notice, onPress }: { notice: NoticeLine; onPress: (n: NoticeLine) => void }) {
  const t = useT();
  const tone = tones[notice.severity] ?? neutral;
  const tappable = notice.loans_query !== null;
  const content = (
    <>
      <View style={[s.bar, { backgroundColor: tone.bar }]} />
      <View style={s.text}>
        <Text style={s.label}>{notice.label}</Text>
        {notice.hint ? <Text style={s.hint}>{notice.hint}</Text> : null}
        {tappable ? null : <Text style={s.note}>{t('Open the website to review')}</Text>}
      </View>
      {tappable ? <Text style={s.chevron} accessible={false}>›</Text> : null}
    </>
  );
  const style = [s.row, { backgroundColor: tone.bg }];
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
  row: { minHeight: touch, flexDirection: 'row', alignItems: 'center', borderRadius: radius.md, borderWidth: 1, borderColor: color.line, overflow: 'hidden', paddingRight: space.md },
  pressed: { opacity: 0.7 },
  bar: { alignSelf: 'stretch', width: 6 },
  text: { flex: 1, paddingVertical: space.md, paddingLeft: space.md, gap: space.xs },
  label: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  hint: { color: color.soft, fontSize: font.small, lineHeight: 18 },
  note: { color: color.soft, fontSize: font.small, fontStyle: 'italic' },
  chevron: { color: color.soft, fontSize: font.title, paddingLeft: space.sm },
});
