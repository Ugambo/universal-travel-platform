import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Alert, Button, Card, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { applyServerErrors } from '../../lib/forms'
import type { Customer, VisaApplication, VisaService } from '../../lib/types'
import { ApplicantFields } from '../visa/ApplicantFields'
import { applicantPayload, applicantSchema, emptyApplicant, type ApplicantValues } from '../visa/applicant'
import { serviceTitle } from '../visa/labels'
import { RequirementList, VisaDisclaimer, VisaFees } from '../visa/shared'
import { useSession } from '../auth/session'
import { needsVerification, VerifyNotice } from './VerifyNotice'
import { useT } from '../../i18n/core'

export default function VisaApplyPage() {
  const t = useT()
  const [params] = useSearchParams()
  const slug = params.get('service') ?? ''
  const navigate = useNavigate()
  const qc = useQueryClient()
  const toast = useToast()
  const { data: session } = useSession()
  const service = useQuery({ queryKey: ['public-visa-service', slug], queryFn: () => get<VisaService>(`/visa/${slug}`), enabled: Boolean(slug) })
  const profile = useQuery({ queryKey: ['customer-profile'], queryFn: () => get<Customer>('/customer/profile') })
  const [formError, setFormError] = useState<string | null>(null)
  const [confirmed, setConfirmed] = useState(false)
  const { register, handleSubmit, reset, setError, watch, formState: { errors, isSubmitting } } = useForm<ApplicantValues>({ resolver: zodResolver(applicantSchema), defaultValues: emptyApplicant })

  useEffect(() => {
    const c = profile.data
    if (!c) return
    reset({
      ...emptyApplicant, first_name: c.first_name, last_name: c.last_name, email: c.email ?? session?.user.email ?? '', phone: c.phone ?? '',
      date_of_birth: c.date_of_birth ?? '', nationality: c.nationality ?? '', passport_issuing_country: c.nationality ?? '',
      passport_number: c.passport_number ?? '', passport_expiry: c.passport_expiry ?? '',
    }, { keepDirtyValues: true })
  }, [profile.data, reset, session?.user.email])

  if (!slug) return <Alert tone="info">{t('Choose a visa service first.')} <Link to="/visa" className="font-medium underline">{t('See visa services')}</Link></Alert>
  if (service.isPending || profile.isPending) return <Spinner />
  if (profile.isError && needsVerification(profile.error)) return <VerifyNotice error={toApiError(profile.error)} />
  if (service.isError) return <Alert>{toApiError(service.error).status === 404 ? t('This visa service is not available.') : toApiError(service.error).message}</Alert>
  const v = service.data

  const onSubmit = handleSubmit(async (values) => {
    setFormError(null)
    try {
      const created = await send<VisaApplication>('post', '/customer/visa-applications', { visa_service: v.slug, ...applicantPayload(values) })
      await qc.invalidateQueries({ queryKey: ['customer-visa'] })
      qc.setQueryData(['customer-visa-application', created.reference], created)
      toast.success(`Application ${created.reference} submitted`)
      navigate(`/account/visa/${created.reference}`)
    } catch (e) {
      const err = applyServerErrors(e, setError)
      setFormError(needsVerification(e) ? err.message : Object.keys(err.fieldErrors).length ? t('Some fields need attention.') : err.message)
    }
  })

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-xl font-semibold text-slate-900">{t('Apply: {service}', { service: serviceTitle(v) })}</h2>
        <p className="text-sm text-slate-600">{t('Fill in the applicant\'s details. You upload the documents on the next page.')}</p>
      </div>
      <VisaDisclaimer text={v.disclaimer} />
      <Card title={t('What you will need')}>
        <RequirementList requirements={v.requirements} validityMonths={v.passport_validity_months}
          onProfile={{ passport_photo: Boolean(profile.data?.documents?.passport_photo), passport_data_page: Boolean(profile.data?.documents?.passport_data_page) }} />
        <div className="mt-4 border-t border-slate-100 pt-4"><VisaFees service={v} /></div>
      </Card>
      <form onSubmit={onSubmit} noValidate aria-label={t('Visa application')} className="space-y-6">
        {formError && <Alert>{formError}</Alert>}
        <Card><ApplicantFields register={register} errors={errors} watch={watch} validityMonths={v.passport_validity_months} /></Card>
        <label className="flex items-start gap-2 text-sm text-slate-700">
          <input type="checkbox" className="mt-1" checked={confirmed} onChange={(e) => setConfirmed(e.target.checked)} />
          <span>{t('I confirm the details are correct, and I understand that the decision on this visa is made by the authority, not by the agency.')}</span>
        </label>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={() => navigate(`/visa/${v.slug}`)}>{t('Back')}</Button>
          <Button type="submit" loading={isSubmitting} disabled={!confirmed}>{t('Submit application')}</Button>
        </div>
      </form>
    </div>
  )
}
