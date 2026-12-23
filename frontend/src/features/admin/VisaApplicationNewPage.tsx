import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate } from 'react-router'
import { ArrowLeft, Search } from 'lucide-react'
import { Alert, Button, Card, Field, Input, PageHeader, Select, Spinner, useToast } from '../../components/ui'
import { get, getPage, send } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import type { Customer, VisaApplication, VisaService } from '../../lib/types'
import { ApplicantFields } from '../visa/ApplicantFields'
import { applicantPayload, applicantSchema, emptyApplicant, type ApplicantValues } from '../visa/applicant'
import { serviceTitle } from '../visa/labels'
import { VisaDisclaimer } from '../visa/shared'
import { useAdmin } from './context'

/** Staff file an application for a customer, e.g. after a visit to the office. */
export default function VisaApplicationNewPage() {
  const { can } = useAdmin()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const [term, setTerm] = useState('')
  const [debounced, setDebounced] = useState('')
  const [customer, setCustomer] = useState<Customer | null>(null)
  const [serviceId, setServiceId] = useState('')
  const [formError, setFormError] = useState<string | null>(null)
  const services = useQuery({ queryKey: ['visa-services', 'all'], queryFn: () => getPage<VisaService>('/agency/visa-services', { per_page: 100, sort: 'name' }) })
  const customers = useQuery({
    queryKey: ['customers', 'visa-pick', debounced], queryFn: () => getPage<Customer>('/agency/customers', { search: debounced, per_page: 8 }),
    enabled: can('customers.view') && debounced.length >= 2,
  })
  const form = useForm<ApplicantValues>({ resolver: zodResolver(applicantSchema), defaultValues: emptyApplicant })

  useEffect(() => { const t = setTimeout(() => setDebounced(term.trim()), 300); return () => clearTimeout(t) }, [term])

  async function pick(c: Customer) {
    const full = await get<Customer>(`/agency/customers/${c.id}`).catch(() => c)
    setCustomer(full)
    const masked = (full.passport_number ?? '').includes('•')
    form.reset({
      ...emptyApplicant, first_name: full.first_name, last_name: full.last_name, email: full.email ?? '', phone: full.phone ?? '',
      date_of_birth: full.date_of_birth ?? '', nationality: full.nationality ?? '', passport_issuing_country: full.nationality ?? '', passport_number: masked ? '' : full.passport_number ?? '', passport_expiry: full.passport_expiry ?? '',
      home_address: full.city ? `${full.city}${full.country_code ? `, ${full.country_code}` : ''}` : '',
    })
  }

  const submit = form.handleSubmit(async (v) => {
    setFormError(null)
    if (!customer || !serviceId) { setFormError('Choose the customer and the visa service.'); return }
    try {
      const created = await send<VisaApplication>('post', '/agency/visa-applications', { ...applicantPayload(v), customer_id: customer.id, visa_service_id: Number(serviceId) })
      await qc.invalidateQueries({ queryKey: ['visa-applications'] })
      toast.success(`Application ${created.reference} created. The applicant was e-mailed.`)
      navigate(`/admin/visa/applications/${created.reference}`)
    } catch (e) {
      const err = applyServerErrors(e, form.setError)
      setFormError(err.fieldErrors.customer_id?.[0] ?? err.fieldErrors.visa_service_id?.[0] ?? (Object.keys(err.fieldErrors).length ? 'Some fields need attention.' : err.message))
    }
  })

  const available = (services.data?.data ?? []).filter((s) => s.status !== 'archived')

  return (
    <>
      <PageHeader title="New visa application" breadcrumbs={<Link to="/admin/visa/applications" className="inline-flex items-center gap-1 hover:underline"><ArrowLeft className="size-4" />Visa applications</Link>} />
      <div className="max-w-4xl space-y-6">
        {formError && <Alert>{formError}</Alert>}
        <Card title="Customer and visa">
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              {!can('customers.view') ? <Alert tone="info">Your role cannot look up customers.</Alert> : customer ? (
                <div className="text-sm">
                  <p className="font-medium text-slate-700">Customer</p>
                  <p className="mt-1 text-slate-900">{customer.full_name} <span className="text-slate-500">({customer.reference})</span></p>
                  <button type="button" className="mt-1 text-brand-ink hover:underline" onClick={() => setCustomer(null)}>Change</button>
                </div>
              ) : (
                <Field label="Find customer" hint="Name, e-mail or reference. Add new customers under Customers first.">{(p) => (
                  <div className="relative">
                    <Search className="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-500" />
                    <Input {...p} className="pl-9" value={term} onChange={(e) => setTerm(e.target.value)} />
                  </div>
                )}</Field>
              )}
              {!customer && debounced.length >= 2 && (
                customers.isPending ? <Spinner /> : (
                  <ul className="mt-2 divide-y divide-slate-100 rounded-lg border border-slate-200" aria-label="Matching customers">
                    {(customers.data?.data ?? []).map((c) => (
                      <li key={c.id}><button type="button" className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50" onClick={() => pick(c)}>{c.full_name} <span className="text-slate-500">· {c.email ?? c.reference}</span></button></li>
                    ))}
                    {customers.data?.data.length === 0 && <li className="px-3 py-2 text-sm text-slate-500">No customer matches.</li>}
                  </ul>
                )
              )}
            </div>
            <Field label="Visa service" required hint="Drafts can be used for applications made in the office">{(p) => (
              <Select {...p} value={serviceId} onChange={(e) => setServiceId(e.target.value)}>
                <option value="">Choose…</option>
                {available.map((s) => <option key={s.id} value={s.id}>{serviceTitle(s)}{s.status === 'draft' ? ' (draft)' : ''}</option>)}
              </Select>
            )}</Field>
          </div>
        </Card>
        <form onSubmit={submit} noValidate aria-label="Applicant" className="space-y-6">
          <Card><ApplicantFields register={form.register} errors={form.formState.errors} watch={form.watch} validityMonths={available.find((s) => String(s.id) === serviceId)?.passport_validity_months} /></Card>
          <VisaDisclaimer text="The applicant receives a confirmation e-mail stating that visa decisions are made by the authority, not by the agency." compact />
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => navigate('/admin/visa/applications')}>Cancel</Button>
            <Button type="submit" loading={form.formState.isSubmitting}>Create application</Button>
          </div>
        </form>
      </div>
    </>
  )
}
