import { Tabs } from 'expo-router';
import { View } from 'react-native';
import { useNoticeCount } from '../../src/NoticeRow';
import { color, font } from '../../src/theme';
import { useSecureScreen } from '../../src/useSecureScreen';

// No icon package: a short bar above the label marks the active tab.
const marker = ({ focused }: { focused: boolean }) => (
  <View style={{ width: 24, height: 4, borderRadius: 2, backgroundColor: focused ? color.cloth : 'transparent' }} />
);

export default function TabsLayout() {
  useSecureScreen(); // the whole signed-in app: no screenshots in release builds
  const notices = useNoticeCount();
  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarIcon: marker,
        tabBarActiveTintColor: color.cloth,
        tabBarInactiveTintColor: color.soft,
        tabBarLabelStyle: { fontSize: font.small, fontWeight: '600' },
        tabBarStyle: { backgroundColor: color.card, borderTopColor: color.line },
        sceneStyle: { backgroundColor: color.paper },
      }}
    >
      <Tabs.Screen name="loans" options={{ title: 'Loans' }} />
      <Tabs.Screen name="customers" options={{ title: 'Customers' }} />
      <Tabs.Screen name="notices" options={{ title: 'Notices', tabBarBadge: notices ? notices : undefined, tabBarBadgeStyle: { backgroundColor: color.danger, color: color.onCloth } }} />
      <Tabs.Screen name="more" options={{ title: 'More' }} />
    </Tabs>
  );
}
