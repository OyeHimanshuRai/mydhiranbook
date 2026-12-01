import { DocumentsCard } from './documents/DocumentsCard';
import { EvidenceUploadCard } from './evidence/EvidenceUploadCard';
import { LoanDetail } from './types/loan';

/** Extension point on the loan screen: each card lives in its own file so features are built apart. Add new cards here only. */
export function LoanExtras({ detail }: { detail: LoanDetail }) {
  return (
    <>
      <EvidenceUploadCard detail={detail} />
      <DocumentsCard detail={detail} />
    </>
  );
}
