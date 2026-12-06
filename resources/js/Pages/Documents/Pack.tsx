import { Head } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import DocumentPackContent, { DocumentPackPayload } from '../../Components/DocumentPackContent';

export default function Pack({
  admission,
  digitalSummary,
  initialDoc = 'all',
  initialMode = 'sheet',
}: DocumentPackPayload) {
  return (
    <AppLayout>
      <Head title={`Review Document Pack — ${admission.patient_name} (${admission.ip_no})`} />
      <DocumentPackContent
        admission={admission}
        digitalSummary={digitalSummary}
        initialDoc={initialDoc}
        initialMode={initialMode}
      />
    </AppLayout>
  );
}
