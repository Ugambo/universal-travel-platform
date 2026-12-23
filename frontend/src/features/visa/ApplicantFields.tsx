import { useMemo } from 'react'
import type { FieldErrors, UseFormRegister, UseFormWatch } from 'react-hook-form'
import { Field, Input, Select, Textarea } from '../../components/ui'
import { countryOptions } from '../../lib/countries'
import type { ApplicantValues } from './applicant'
import { FUNDING_LABELS, GENDER_LABELS, MARITAL_LABELS } from './labels'
import { useT } from '../../i18n/core'

function Legend({ title, hint }: { title: string; hint?: string }) {
  return (
    <legend className="mb-2 sm:col-span-2">
      <span className="text-sm font-semibold text-slate-900">{title}</span>
      {hint && <span className="mt-0.5 block text-xs font-normal text-slate-500">{hint}</span>}
    </legend>
  )
}

/**
 * The applicant and trip details most visa forms ask for. `validityMonths` is
 * the service's passport validity rule, shown as a hint; the server enforces it.
 */
export function ApplicantFields({ register, errors, watch, passportHint, validityMonths }: {
  register: UseFormRegister<ApplicantValues>
  errors: FieldErrors<ApplicantValues>
  watch: UseFormWatch<ApplicantValues>
  passportHint?: string
  validityMonths?: number | null
}) {
  const t = useT()
  const countries = useMemo(() => countryOptions(), [])
  const funding = watch('funding_source')
  const refused = watch('previous_refusal')
  const countrySelect = (name: 'nationality' | 'passport_issuing_country') => (p: object) => (
    <Select {...p} {...register(name)}><option value="">{t('Choose…')}</option>{countries.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</Select>
  )

  return (
    <div className="space-y-8">
      <fieldset className="grid gap-4 sm:grid-cols-2">
        <Legend title={t('Applicant (as shown on the passport)')} />
        <Field label={t('First name(s)')} error={errors.first_name?.message} required>{(p) => <Input {...p} autoComplete="given-name" {...register('first_name')} />}</Field>
        <Field label={t('Last name')} error={errors.last_name?.message} required>{(p) => <Input {...p} autoComplete="family-name" {...register('last_name')} />}</Field>
        <Field label={t('Sex (as on the passport)')} error={errors.gender?.message} required>{(p) => (
          <Select {...p} {...register('gender')}><option value="">{t('Choose…')}</option>{Object.entries(GENDER_LABELS).map(([k, l]) => <option key={k} value={k}>{t(l)}</option>)}</Select>
        )}</Field>
        <Field label={t('Marital status')} error={errors.marital_status?.message}>{(p) => (
          <Select {...p} {...register('marital_status')}><option value="">{t('Choose…')}</option>{Object.entries(MARITAL_LABELS).map(([k, l]) => <option key={k} value={k}>{t(l)}</option>)}</Select>
        )}</Field>
        <Field label={t('Date of birth')} error={errors.date_of_birth?.message} required>{(p) => <Input {...p} type="date" autoComplete="bday" {...register('date_of_birth')} />}</Field>
        <Field label={t('Place of birth')} error={errors.place_of_birth?.message} required hint={t('Town and country, e.g. Katsina, Nigeria')}>{(p) => <Input {...p} {...register('place_of_birth')} />}</Field>
        <Field label={t('Nationality')} error={errors.nationality?.message} required>{countrySelect('nationality')}</Field>
      </fieldset>

      <fieldset className="grid gap-4 sm:grid-cols-2">
        <Legend title={t('Passport')} hint={validityMonths ? t('For this visa the passport must be valid for at least {months} months after your return date.', { months: validityMonths }) : undefined} />
        <Field label={t('Passport number')} error={errors.passport_number?.message} required hint={passportHint ?? t('Stored encrypted. Only staff allowed to see identity documents can read it.')}>{(p) => <Input {...p} autoComplete="off" {...register('passport_number')} />}</Field>
        <Field label={t('Issuing country')} error={errors.passport_issuing_country?.message} required>{countrySelect('passport_issuing_country')}</Field>
        <Field label={t('Date of issue')} error={errors.passport_issue_date?.message} required>{(p) => <Input {...p} type="date" {...register('passport_issue_date')} />}</Field>
        <Field label={t('Passport expiry date')} error={errors.passport_expiry?.message} required>{(p) => <Input {...p} type="date" {...register('passport_expiry')} />}</Field>
      </fieldset>

      <fieldset className="grid gap-4 sm:grid-cols-2">
        <Legend title={t('Contact and work')} />
        <Field label={t('E-mail')} error={errors.email?.message} required hint={t('Status updates go to this address')}>{(p) => <Input {...p} type="email" autoComplete="email" {...register('email')} />}</Field>
        <Field label={t('Phone')} error={errors.phone?.message} required>{(p) => <Input {...p} type="tel" autoComplete="tel" {...register('phone')} />}</Field>
        <Field label={t('Home address')} error={errors.home_address?.message} required className="sm:col-span-2" hint={t('Stored encrypted.')}>{(p) => <Textarea {...p} rows={2} autoComplete="street-address" {...register('home_address')} />}</Field>
        <Field label={t('Occupation')} error={errors.occupation?.message} required hint={t('e.g. Teacher, trader, student, retired')}>{(p) => <Input {...p} autoComplete="organization-title" {...register('occupation')} />}</Field>
        <Field label={t('Employer, business or school')} error={errors.employer?.message}>{(p) => <Input {...p} autoComplete="organization" {...register('employer')} />}</Field>
      </fieldset>

      <fieldset className="grid gap-4 sm:grid-cols-2">
        <Legend title={t('Trip')} />
        <Field label={t('Planned travel date')} error={errors.travel_date?.message} required>{(p) => <Input {...p} type="date" {...register('travel_date')} />}</Field>
        <Field label={t('Planned return date')} error={errors.return_date?.message}>{(p) => <Input {...p} type="date" {...register('return_date')} />}</Field>
        <Field label={t('Purpose of the trip')} error={errors.purpose?.message} required className="sm:col-span-2">{(p) => <Textarea {...p} rows={3} {...register('purpose')} />}</Field>
        <Field label={t('Where you will stay')} error={errors.accommodation?.message} className="sm:col-span-2" hint={t('Hotel name and address, or the name and address of your host')}>{(p) => <Input {...p} {...register('accommodation')} />}</Field>
        <Field label={t('Who is paying for the trip?')} error={errors.funding_source?.message} required>{(p) => (
          <Select {...p} {...register('funding_source')}><option value="">{t('Choose…')}</option>{Object.entries(FUNDING_LABELS).map(([k, l]) => <option key={k} value={k}>{t(l)}</option>)}</Select>
        )}</Field>
        {funding === 'sponsor' && (
          <Field label={t('Sponsor')} error={errors.sponsor_details?.message} required hint={t('Name, relationship to you, and where they live')}>{(p) => <Input {...p} {...register('sponsor_details')} />}</Field>
        )}
      </fieldset>

      <fieldset className="grid gap-4 sm:grid-cols-2">
        <Legend title={t('Travel history')} />
        <div className="sm:col-span-2" role="radiogroup" aria-labelledby="refusal-question" aria-describedby={errors.previous_refusal ? 'refusal-error' : undefined}>
          <p id="refusal-question" className="text-sm font-medium text-slate-700">{t('Have you ever been refused a visa or entry to any country?')} <span className="text-red-600" aria-hidden>*</span></p>
          <div className="mt-2 flex gap-6 text-sm text-slate-800">
            <label className="flex items-center gap-2"><input type="radio" value="no" {...register('previous_refusal')} />{t('No')}</label>
            <label className="flex items-center gap-2"><input type="radio" value="yes" {...register('previous_refusal')} />{t('Yes')}</label>
          </div>
          {errors.previous_refusal?.message && <p id="refusal-error" className="mt-1 text-sm text-red-600">{t(errors.previous_refusal.message)}</p>}
        </div>
        {refused === 'yes' && (
          <Field label={t('Details of the refusal')} error={errors.refusal_details?.message} required className="sm:col-span-2" hint={t('Which country, when, and the reason given. Embassies check this, so be complete.')}>{(p) => <Textarea {...p} rows={2} {...register('refusal_details')} />}</Field>
        )}
      </fieldset>

      <fieldset className="grid gap-4 sm:grid-cols-2">
        <Legend title={t('Emergency contact (optional)')} hint={t('Someone at home the agency can call if they cannot reach you.')} />
        <Field label={t('Emergency contact name')} error={errors.emergency_contact_name?.message}>{(p) => <Input {...p} {...register('emergency_contact_name')} />}</Field>
        <Field label={t('Emergency contact phone')} error={errors.emergency_contact_phone?.message}>{(p) => <Input {...p} type="tel" {...register('emergency_contact_phone')} />}</Field>
      </fieldset>
    </div>
  )
}
