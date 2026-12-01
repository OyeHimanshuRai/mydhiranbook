import { useLocalSearchParams } from 'expo-router';
import { CustomerForm, FormShell } from '../../src/customers/CustomerForm';

export default function NewCustomer() {
  const { returnTo } = useLocalSearchParams<{ returnTo?: string | string[] }>();
  return (
    <FormShell title="Add customer">
      <CustomerForm mode="create" returnTo={Array.isArray(returnTo) ? returnTo[0] : returnTo} />
    </FormShell>
  );
}
