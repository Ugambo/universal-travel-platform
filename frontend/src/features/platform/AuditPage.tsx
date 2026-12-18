import { PageHeader } from '../../components/ui'
import { AuditTable } from '../admin/AuditLogPage'

export default function AuditPage() {
  return (
    <>
      <PageHeader title="Platform audit log" description="Administrative actions across the platform." />
      <AuditTable endpoint="/admin/audit-logs" />
    </>
  )
}
