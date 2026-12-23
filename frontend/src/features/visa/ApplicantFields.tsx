import { useMemo } from 'react'
import type { FieldErrors, UseFormRegister } from 'react-hook-form'
import { Field, Input, Select, Textarea } from '../../components/ui'
import { countryOptions } from '../../lib/countries'
import type { ApplicantValues } from './applicant'
import { useT } from '../../i18n/core'

/** Applicant and travel fields of a visa application form. */
export function ApplicantFields({ register, errors, passportHint }: { register: UseFormRegister<ApplicantValues>; errors: FieldErrors<ApplicantValues>; passportHint?: string }) {
  const t = useT()
  const countries = useMemo(() => countryOptions(), [])
  return (
    <div className="space-y-6">
      <fieldset className="grid gap-4 sm:grid-cols-2">
        <legend className="mb-2 text-sm font-semibold text-slate-900">{t('Applicant (as shown on the passport)')}</legend>
        <Field label={t('First name(s)')} error={errors.first_name?.message} required>{(p) => <Input {...p} autoComplete="given-name" {...register('first_name')} />}</Field>
        <Field label={t('Last name')} error={errors.last_name?.message} required>{(p) => <Input {...p} autoComplete="family-name" {...register('last_name')} />}</Field>
        <Field label={t('E-mail')} error={errors.email?.message} required hint={t('Status updates go to this address')}>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
        <Field label={t('Phone')} error={errors.phone?.message}>{(p) => <Input {...p} type="tel" autoComplete="tel" {...register('phone')} />}</Field>
        <Field label={t('Date of birth')} error={errors.date_of_birth?.message} required>{(p) => <Input {...p} type="date" {...register('date_of_birth')} />}</Field>
        <Field label={t('Nationality')} error={errors.nationality?.message} required>{(p) => (
          <Select {...p} {...register('nationality')}><option value="">{t('Choose…')}</option>{countries.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</Select>
        )}</Field>
        <Field label={t('Passport number')} error={errors.passport_number?.message} required hint={passportHint ?? t('Stored encrypted. Only staff allowed to see identity documents can read it.')}>{(p) => <Input {...p} autoComplete="off" {...register('passport_number')} />}</Field>
        <Field label={t('Passport expiry date')} error={errors.passport_expiry?.message} required>{(p) => <Input {...p} type="date" {...register('passport_expiry')} />}</Field>
      </fieldset>
      <fieldset className="grid gap-4 sm:grid-cols-2">
        <legend className="mb-2 text-sm font-semibold text-slate-900">{t('Trip')}</legend>
        <Field label={t('Planned travel date')} error={errors.travel_date?.message}>{(p) => <Input {...p} type="date" {...register('travel_date')} />}</Field>
        <Field label={t('Planned return date')} error={errors.return_date?.message}>{(p) => <Input {...p} type="date" {...register('return_date')} />}</Field>
        <Field label={t('Purpose of the trip')} error={errors.purpose?.message} className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('purpose')} />}</Field>
      </fieldset>
    </div>
  )
}
