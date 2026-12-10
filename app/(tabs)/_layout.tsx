import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router';
import { Text, View, type ColorValue } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuth } from '../../src/auth';
import { useT } from '../../src/i18n';
import { NoticePopup } from '../../src/NoticePopup';
import { useNoticeCount } from '../../src/NoticeRow';
import { color } from '../../src/theme';
import { useSecureScreen } from '../../src/useSecureScreen';

type IconName = keyof typeof Ionicons.glyphMap;

// Icon + label on every tab (the active one gets a filled icon on a soft pill): never colour alone, thumb-sized, labels never clipped.
const tabIcon = (name: string) =>
  function TabIcon({ focused, color: tint }: { focused: boolean; color: ColorValue }) {
    return (
      <View style={{ width: 60, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: focused ? color.clothTint : 'transparent' }}>
        <Ionicons name={(focused ? name : `${name}-outline`) as IconName} size={24} color={tint as string} />
      </View>
    );
  };

// A label that follows the phone's text size up to 1.3x, with a line height that keeps Devanagari and Gujarati marks from clipping.
const tabLabel = (text: string) =>
  function TabLabel({ focused, color: tint }: { focused: boolean; color: ColorValue }) {
    return (
      <Text numberOfLines={1} maxFontSizeMultiplier={1.3} style={{ color: tint, fontSize: 12, lineHeight: 18, fontWeight: focused ? '600' : '500', marginTop: 2 }}>
        {text}
      </Text>
    );
  };

export default function TabsLayout() {
  useSecureScreen(); // the whole signed-in app: no screenshots in release builds
  const notices = useNoticeCount();
  const { profile } = useAuth();
  const canView = !profile || profile.permissions.includes('dhiran.view');
  const t = useT();
  const insets = useSafeAreaInsets();
  const badge = notices ? (notices > 99 ? '99+' : notices) : undefined;
  return (
    <>
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: color.cloth,
        tabBarInactiveTintColor: color.soft,
        tabBarHideOnKeyboard: true,
        tabBarStyle: {
          backgroundColor: color.card,
          borderTopColor: color.line,
          height: 68 + insets.bottom,
          paddingTop: 8,
          paddingBottom: Math.max(insets.bottom, 10), // clear of the gesture bar / home indicator
        },
        tabBarItemStyle: { minHeight: 48 },
        sceneStyle: { backgroundColor: color.paper },
      }}
    >
      {/* Loans and Customers are read with dhiran.view: without it the tab is not there (the server refuses those calls anyway). */}
      <Tabs.Screen name="loans" options={{ href: canView ? undefined : null, title: t('Loans'), tabBarIcon: tabIcon('wallet'), tabBarLabel: tabLabel(t('Loans')), tabBarAccessibilityLabel: t('Loans') }} />
      <Tabs.Screen name="customers" options={{ href: canView ? undefined : null, title: t('Customers'), tabBarIcon: tabIcon('people'), tabBarLabel: tabLabel(t('Customers')), tabBarAccessibilityLabel: t('Customers') }} />
      <Tabs.Screen
        name="notices"
        options={{
          title: t('Notices'),
          tabBarIcon: tabIcon('notifications'),
          tabBarLabel: tabLabel(t('Notices')),
          tabBarAccessibilityLabel: notices ? t('Notices, {n} new', { n: notices }) : t('Notices'),
          tabBarBadge: badge,
          tabBarBadgeStyle: { backgroundColor: color.danger, color: color.onCloth, fontSize: 11, fontWeight: '600', minWidth: 18, height: 18, lineHeight: 16 },
        }}
      />
      <Tabs.Screen name="more" options={{ title: t('More'), tabBarIcon: tabIcon('ellipsis-horizontal'), tabBarLabel: tabLabel(t('More')), tabBarAccessibilityLabel: t('More') }} />
    </Tabs>
    <NoticePopup />
    </>
  );
}
