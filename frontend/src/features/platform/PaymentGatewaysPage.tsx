import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Alert, Badge, Button, Card, PageHeader, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import type { PlatformGatewayRow, PlatformSettingsState } from '../../lib/types'

export default function PaymentGatewaysPage() {
  const qc = useQueryClient()
  const toast = useToast()
  const q = useQuery({ queryKey: ['platform-gateways'], queryFn: () => get<PlatformGatewayRow[]>('/admin/payment-gateways') })
  const toggle = useMutation({
    mutationFn: ({ key, offered }: { key: string; offered: boolean }) => send<PlatformSettingsState>('put', '/admin/settings', { payment_gateways: { [key]: offered } }),
    onSuccess: (s, v) => {
      qc.setQueryData(['platform-settings'], s)
      qc.invalidateQueries({ queryKey: ['platform-gateways'] })
      toast.success(v.offered ? 'Gateway offered to agencies' : 'Gateway withdrawn')
    },
    onError: (e) => toast.error(toApiError(e).message),
  })

  return (
    <>
      <PageHeader title="Payment gateways" description="Which gateways agencies may use for online payments. Each agency connects its own account; the platform never sees card details or holds the funds." />
      {q.isPending ? <Spinner /> : q.isError ? <Alert>{toApiError(q.error).message}</Alert> : (
        <div className="grid max-w-5xl gap-4 md:grid-cols-3">
          {q.data.map((g) => (
            <Card key={g.gateway}>
              <article aria-label={g.label} className="space-y-3">
                <div className="flex items-center justify-between">
                  <h2 className="text-lg font-semibold text-slate-900">{g.label}</h2>
                  <Badge tone={g.offered ? 'green' : 'gray'}>{g.offered ? 'Offered' : 'Not offered'}</Badge>
                </div>
                <dl className="space-y-1 text-sm">
                  <div className="flex justify-between"><dt className="text-slate-500">Agencies with keys</dt><dd className="font-medium">{g.agencies_configured}</dd></div>
                  <div className="flex justify-between"><dt className="text-slate-500">Enabled, test mode</dt><dd className="font-medium">{g.agencies_enabled_test}</dd></div>
                  <div className="flex justify-between"><dt className="text-slate-500">Enabled, live</dt><dd className="font-medium">{g.agencies_enabled_live}</dd></div>
                  <div className="flex justify-between"><dt className="text-slate-500">Payments, last 30 days</dt><dd className="font-medium">{g.payments_30d.succeeded} succeeded of {g.payments_30d.total}</dd></div>
                </dl>
                <p className="text-xs text-slate-500">Currencies: {g.supported_currencies ? g.supported_currencies.join(', ') : 'any supported by the agency’s account'}</p>
                <Button size="sm" variant={g.offered ? 'secondary' : 'primary'} loading={toggle.isPending && toggle.variables?.key === g.gateway}
                  onClick={() => toggle.mutate({ key: g.gateway, offered: !g.offered })}>{g.offered ? 'Stop offering' : 'Offer to agencies'}</Button>
              </article>
            </Card>
          ))}
        </div>
      )}
      <p className="mt-6 max-w-3xl text-sm text-slate-500">
        Withdrawing a gateway stops new checkouts and stops agencies switching it on. Payments already started are still verified with the gateway, and refunds still work.
      </p>
    </>
  )
}
