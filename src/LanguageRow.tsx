import { Pressable, StyleSheet, Text, View } from 'react-native';
import { LANGS, setLang, useLang, useT } from './i18n';
import { color, font, radius, space, touch } from './theme';

/** More tab: pick the app language (English, Hindi, Gujarati, Marathi). Saved on this phone. */
export function LanguageRow() {
  const t = useT();
  const lang = useLang();
  return (
    <View style={s.card}>
      <Text style={s.label}>{t('Language')}</Text>
      <View style={s.chips}>
        {LANGS.map((l) => (
          <Pressable key={l.code} style={[s.chip, lang === l.code && s.chipOn]} onPress={() => setLang(l.code)} accessibilityRole="button" accessibilityState={{ selected: lang === l.code }}>
            <Text style={[s.chipText, lang === l.code && s.chipTextOn]}>{l.name}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
  label: { color: color.ink, fontSize: font.body, fontWeight: '700' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space.sm },
  chip: { minHeight: touch, paddingHorizontal: space.md, justifyContent: 'center', borderRadius: radius.md, borderWidth: 1, borderColor: color.line, backgroundColor: color.paper },
  chipOn: { backgroundColor: color.cloth, borderColor: color.cloth },
  chipText: { color: color.ink, fontSize: font.body, fontWeight: '600' },
  chipTextOn: { color: color.onCloth },
});
