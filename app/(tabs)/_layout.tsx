import { Tabs } from 'expo-router';
import { View } from 'react-native';
import { color, font } from '../../src/theme';

// No icon package: a short bar above the label marks the active tab.
const marker = ({ focused }: { focused: boolean }) => (
  <View style={{ width: 24, height: 4, borderRadius: 2, backgroundColor: focused ? color.cloth : 'transparent' }} />
);

export default function TabsLayout() {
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
      <Tabs.Screen name="notices" options={{ title: 'Notices' }} />
      <Tabs.Screen name="more" options={{ title: 'More' }} />
    </Tabs>
  );
}
