import { Redirect } from 'expo-router';

// "/" has no screen of its own any more; the tabs live under (tabs). Safe to delete this file.
export default function Index() {
  return <Redirect href="/loans" />;
}
