import { useQuery } from '@tanstack/react-query'
import { AlertTriangle, CheckCircle2, RefreshCw, XCircle } from 'lucide-react'
import { Alert, Badge, Button, Card, PageHeader, Spinner } from '../../components/ui'
import { get, toApiError } from '../../lib/api'
import { formatDateTime } from '../../lib/format'

type Level = 'ok' | 'warning' | 'critical'
interface Task { task: string; schedule: string; state: string; last_started_at?: string; last_succeeded_at?: string; last_failed_at?: string; last_error?: string }
interface Check { key: string; label: string; status: Level; message: string; details: Record<string, unknown> & { tasks?: Task[] } }
interface Report {
  status: Level
  checked_at: string
  environment: string
  application: { version: string; php: string; laravel: string; tenancy_mode: string }
  checks: Check[]
}

const LEVELS: Record<Level, { label: string; tone: 'green' | 'yellow' | 'red'; Icon: typeof CheckCircle2; className: string }> = {
  ok: { label: 'OK', tone: 'green', Icon: CheckCircle2, className: 'text-emerald-600' },
  warning: { label: 'Needs attention', tone: 'yellow', Icon: AlertTriangle, className: 'text-amber-600' },
  critical: { label: 'Critical', tone: 'red', Icon: XCircle, className: 'text-red-600' },
}

const TASK_TONES: Record<string, 'green' | 'yellow' | 'red' | 'gray'> = { ok: 'green', failed: 'red', missed: 'yellow' }

function StatusBadge({ level }: { level: Level }) {
  const { label, tone, Icon } = LEVELS[level]
  return <Badge tone={tone}><Icon className="mr-1 size-3.5" aria-hidden />{label}</Badge>
}

export default function SystemStatusPage() {
  const q = useQuery({ queryKey: ['platform-system-status'], queryFn: () => get<Report>('/admin/system-status'), refetchInterval: 60_000 })
  const report = q.data
  const tasks = report?.checks.find((c) => c.key === 'scheduled_tasks')?.details.tasks ?? []

  return (
    <>
      <PageHeader
        title="System status"
        description="Live checks of the database, queue worker, scheduler, backups and production settings. The same report is available to external monitoring at /api/v1/health/details with the monitoring token."
        actions={<Button variant="secondary" loading={q.isFetching} onClick={() => q.refetch()}><RefreshCw className="size-4" aria-hidden />Check again</Button>}
      />
      {q.isPending ? <Spinner label="Checking" /> : q.isError ? <Alert>{toApiError(q.error).message}</Alert> : report && (
        <div className="space-y-6">
          <div role="status" className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-2xl border border-slate-200 bg-surface p-5 shadow-sm">
            <div className="flex items-center gap-3">
              {(() => { const { Icon, className } = LEVELS[report.status]; return <Icon className={`size-8 ${className}`} aria-hidden /> })()}
              <div>
                <p className="text-lg font-semibold text-slate-900">{report.status === 'ok' ? 'All checks pass' : report.status === 'warning' ? 'Some checks need attention' : 'Something is not working'}</p>
                <p className="text-sm text-slate-500">Checked {formatDateTime(report.checked_at)} · refreshes every minute</p>
              </div>
            </div>
            <dl className="ml-auto grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-4">
              <div><dt className="text-slate-500">Environment</dt><dd className="font-medium text-slate-900">{report.environment}</dd></div>
              <div><dt className="text-slate-500">Version</dt><dd className="font-medium text-slate-900">{report.application.version}</dd></div>
              <div><dt className="text-slate-500">Mode</dt><dd className="font-medium text-slate-900">{report.application.tenancy_mode === 'single' ? 'Standalone' : 'Multi-tenant'}</dd></div>
              <div><dt className="text-slate-500">PHP / Laravel</dt><dd className="font-medium text-slate-900">{report.application.php} / {report.application.laravel}</dd></div>
            </dl>
          </div>

          <Card title="Checks">
            <ul className="-my-3 divide-y divide-slate-100">
              {report.checks.map((c) => (
                <li key={c.key} className="flex flex-col gap-1 py-3 sm:flex-row sm:items-start sm:gap-4">
                  <span className="w-56 shrink-0 font-medium text-slate-900">{c.label}</span>
                  <span className="w-40 shrink-0"><StatusBadge level={c.status} /></span>
                  <span className="text-sm text-slate-700">{c.message}</span>
                </li>
              ))}
            </ul>
          </Card>

          {tasks.length > 0 && (
            <Card title="Scheduled tasks">
              <div className="-mx-5 -my-5 overflow-x-auto">
                <table className="min-w-full text-sm">
                  <caption className="sr-only">Scheduled tasks and their latest outcome</caption>
                  <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr><th scope="col" className="px-5 py-2">Task</th><th scope="col" className="px-5 py-2">Schedule (cron)</th><th scope="col" className="px-5 py-2">State</th><th scope="col" className="px-5 py-2">Last success</th><th scope="col" className="px-5 py-2">Last failure</th></tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {tasks.map((t) => (
                      <tr key={t.task}>
                        <td className="px-5 py-2 font-mono text-xs text-slate-900">{t.task}</td>
                        <td className="px-5 py-2 font-mono text-xs text-slate-700">{t.schedule}</td>
                        <td className="px-5 py-2"><Badge tone={TASK_TONES[t.state] ?? 'gray'}>{t.state}</Badge>{t.last_error && <p className="mt-1 max-w-sm text-xs text-slate-500">{t.last_error}</p>}</td>
                        <td className="px-5 py-2 text-slate-700">{t.last_succeeded_at ? formatDateTime(t.last_succeeded_at) : '—'}</td>
                        <td className="px-5 py-2 text-slate-700">{t.last_failed_at ? formatDateTime(t.last_failed_at) : '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Card>
          )}
        </div>
      )}
    </>
  )
}
