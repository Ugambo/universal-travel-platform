import { useEffect } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from '../../lib/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Alert, Button, Card, Checkbox, Field, Input, Select, Spinner, useToast } from '../../components/ui'
import { get, send, toApiError } from '../../lib/api'
import { applyServerErrors, nullifyEmpty } from '../../lib/forms'
import type { Customer } from '../../lib/types'
import { needsVerification, VerifyNotice } from './VerifyNotice'
import { ProfilePhoto } from '../auth/ProfilePhoto'
import { PassportDocuments } from './PassportDocuments'
import { LANGUAGE_NAMES, useLanguage } from '../../i18n'
import { useT } from '../../i18n/core'

const optional = z.string().optional()
const schema = z.object({
  first_name: z.string().trim().min(1, 'Required').max(100),
  last_name: z.string().trim().min(1, 'Required').max(100),
  phone: optional,
  city: optional,
  country_code: z.string().regex(/^([A-Za-z]{2})?$/, 'Use a 2-letter country code').optional(),
  nationality: z.string().regex(/^([A-Za-z]{2})?$/, 'Use a 2-letter country code').optional(),
  date_of_birth: optional,
  passport_number: z.string().regex(/^[A-Za-z0-9]*$/, 'Letters and numbers only').max(30).optional(),
  passport_expiry: optional,
  nin: z.string().trim().regex(/^(\d{11})?$/, 'A NIN is 11 digits.').optional(),
  marketing_opt_in: z.boolean().optional(),
  text_updates: z.boolean().optional(),
  locale: z.string().optional(),
})
type Values = z.infer<typeof schema>

export default function ProfilePage() {
  const t = useT()
  const qc = useQueryClient()
  const toast = useToast()
  const { offered } = useLanguage()
  const choosesLanguage = offered.length > 1
  const query = useQuery({ queryKey: ['customer-profile'], queryFn: () => get<Customer>('/customer/profile') })
  const { register, handleSubmit, reset, setError, formState: { errors, isSubmitting, isDirty } } = useForm<Values>({ resolver: zodResolver(schema) })

  useEffect(() => {
    if (query.data) {
      const c = query.data
      reset({ first_name: c.first_name, last_name: c.last_name, phone: c.phone ?? '', city: c.city ?? '', country_code: c.country_code ?? '', nationality: c.nationality ?? '', date_of_birth: c.date_of_birth ?? '', passport_number: c.passport_number ?? '', passport_expiry: c.passport_expiry ?? '', nin: c.nin ?? '', marketing_opt_in: c.marketing_opt_in, text_updates: c.text_updates ?? false, locale: c.locale && offered.includes(c.locale as never) ? c.locale : 'en' }, { keepDirtyValues: true }) // a document upload refreshes the profile; unsaved edits stay
    }
  }, [query.data, reset, offered])

  if (query.isPending) return <Spinner />
  if (query.isError) return needsVerification(query.error) ? <VerifyNotice error={toApiError(query.error)} /> : <Alert>{toApiError(query.error).message}</Alert>

  const onSubmit = handleSubmit(async (v) => {
    try {
      const { locale, ...rest } = v
      const updated = await send<Customer>('put', '/customer/profile', { ...nullifyEmpty(rest), ...(choosesLanguage ? { locale } : {}) })
      qc.setQueryData(['customer-profile'], updated)
      toast.success(t('Profile saved'))
    } catch (e) {
      toast.error(applyServerErrors(e, setError).message)
    }
  })

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-6">
      <Card title={t('Profile picture')}>
        <ProfilePhoto />
      </Card>
      <Card title={t('Personal details')}>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label={t('First name')} error={errors.first_name?.message} required>{(p) => <Input {...p} {...register('first_name')} />}</Field>
          <Field label={t('Last name')} error={errors.last_name?.message} required>{(p) => <Input {...p} {...register('last_name')} />}</Field>
          <Field label={t('E-mail')} hint={t('Contact the agency to change your e-mail.')}>{(p) => <Input {...p} value={query.data.email ?? ''} disabled />}</Field>
          <Field label={t('Phone')} error={errors.phone?.message}>{(p) => <Input {...p} type="tel" {...register('phone')} />}</Field>
          <Field label={t('City')} error={errors.city?.message}>{(p) => <Input {...p} {...register('city')} />}</Field>
          <Field label={t('Country (ISO code)')} error={errors.country_code?.message}>{(p) => <Input {...p} maxLength={2} {...register('country_code')} />}</Field>
          <Field label={t('Date of birth')} error={errors.date_of_birth?.message}>{(p) => <Input {...p} type="date" {...register('date_of_birth')} />}</Field>
          <Field label={t('NIN (optional)')} error={errors.nin?.message} hint={t('National Identification Number, 11 digits. Stored encrypted; only you and authorised agency staff can see it.')}>
            {(p) => <Input {...p} inputMode="numeric" maxLength={11} autoComplete="off" {...register('nin')} />}
          </Field>
        </div>
      </Card>
      <Card title={t('Travel document')}>
        <p className="mb-4 text-sm text-slate-500">{t('Stored encrypted and only visible to you and authorised agency staff.')}</p>
        <div className="grid gap-4 sm:grid-cols-3">
          <Field label={t('Nationality (ISO code)')} error={errors.nationality?.message}>{(p) => <Input {...p} maxLength={2} {...register('nationality')} />}</Field>
          <Field label={t('Passport number')} error={errors.passport_number?.message}>{(p) => <Input {...p} autoComplete="off" {...register('passport_number')} />}</Field>
          <Field label={t('Passport expiry')} error={errors.passport_expiry?.message}>{(p) => <Input {...p} type="date" {...register('passport_expiry')} />}</Field>
        </div>
      </Card>
      <Card title={t('Passport documents')}>
        <PassportDocuments customer={query.data} base="/customer/documents"
          onChanged={(c) => qc.setQueryData<Customer>(['customer-profile'], (old) => old && { ...old, documents: c.documents })} />
      </Card>
      <Card>
        <div className="space-y-4">
          <Checkbox label={t('Send me booking updates by SMS or WhatsApp')} description={t('Short messages about your bookings, payments and visa applications, to the phone number above, if the agency offers text updates. E-mails are always sent.')} {...register('text_updates')} />
          <Checkbox label={t('Send me travel offers and news')} {...register('marketing_opt_in')} />
          {choosesLanguage && (
            <Field label={t('Language for e-mails and messages')} hint={t('Booking, payment and visa e-mails, and text updates, are written in this language.')}>{(p) => (
              <Select {...p} {...register('locale')}>{offered.map((l) => <option key={l} value={l} lang={l}>{LANGUAGE_NAMES[l]}</option>)}</Select>
            )}</Field>
          )}
        </div>
      </Card>
      <Button type="submit" loading={isSubmitting} disabled={!isDirty}>{t('Save changes')}</Button>
    </form>
  )
}
