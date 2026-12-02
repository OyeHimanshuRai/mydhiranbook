import { StyleSheet, View } from 'react-native';
import { Dropdown } from './Dropdown';
import { LANGS, setLang, useLang } from './i18n';
import { color, radius, space } from './theme';

/** More tab: pick the app language (English, Hindi, Gujarati, Marathi). Saved on this phone. */
export function LanguageRow() {
  const lang = useLang();
  return (
    <View style={s.card}>
      <Dropdown label="Language" options={LANGS.map((l) => ({ value: l.code, label: l.name }))} value={lang} onChange={(v) => setLang(v as typeof lang)} />
    </View>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: color.card, borderRadius: radius.md, borderWidth: 1, borderColor: color.line, padding: space.md, gap: space.sm },
});
