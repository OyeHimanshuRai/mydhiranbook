import { useState } from 'react';
import { Screen } from '../../src/more/common';
import { ImportGate } from '../../src/more/ImportGate';
import { OldLoanForm } from '../../src/more/OldLoanForm';

export default function NewOldLoan() {
  const [n, setN] = useState(0); // a new form key per "add another": fresh values and a fresh idempotency key
  return (
    <ImportGate title="Add old loan">
      <Screen title="Add old loan">
        <OldLoanForm key={n} onAnother={() => setN((x) => x + 1)} />
      </Screen>
    </ImportGate>
  );
}
