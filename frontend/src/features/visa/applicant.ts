import { z } from '../../lib/zod'
import type { VisaApplication } from '../../lib/types'

const date = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Choose a date')
const optDate = z.union([z.literal(''), date])
const today = () => new Date().toISOString().slice(0, 10)
const country = (message: string) => z.string().regex(/^[A-Za-z]{2}$/, message)

/** Mirrors VisaApplicantRules on the server, which re-validates everything (and checks the service's passport validity rule). */
export const applicantSchema = z.object({
  first_name: z.string().trim().min(1, 'Required').max(100),
  last_name: z.string().trim().min(1, 'Required').max(100),
  gender: z.enum(['female', 'male', 'unspecified'], { message: 'Choose one' }),
  email: z.string().trim().email('Enter a valid e-mail address').max(255),
  phone: z.string().trim().min(7, 'Enter a phone number the agency can reach').max(50),
  home_address: z.string().trim().min(1, 'Required').max(500),
  date_of_birth: date.refine((v) => v < today(), 'Must be in the past'),
  place_of_birth: z.string().trim().min(1, 'Required').max(150),
  marital_status: z.string(),
  nationality: country('Choose a nationality'),
  occupation: z.string().trim().min(1, 'Required').max(150),
  employer: z.string().max(300),
  passport_number: z.string().trim().min(5, 'At least 5 characters').max(30).regex(/^[A-Za-z0-9 ]+$/, 'Letters and digits only'),
  passport_issuing_country: country('Choose the country that issued the passport'),
  passport_issue_date: date.refine((v) => v <= today(), 'Cannot be in the future'),
  passport_expiry: date.refine((v) => v > today(), 'The passport has expired'),
  travel_date: date.refine((v) => v > today(), 'Must be in the future'),
  return_date: optDate,
  purpose: z.string().trim().min(1, 'Required').max(2000),
  accommodation: z.string().max(500),
  funding_source: z.enum(['self', 'sponsor', 'employer', 'other'], { message: 'Choose one' }),
  sponsor_details: z.string().max(500),
  previous_refusal: z.enum(['no', 'yes'], { message: 'Choose one' }),
  refusal_details: z.string().max(1000),
  emergency_contact_name: z.string().max(150),
  emergency_contact_phone: z.string().max(50),
})
  .refine((v) => !v.return_date || v.return_date >= v.travel_date, { path: ['return_date'], message: 'Must be on or after the travel date' })
  .refine((v) => v.passport_issue_date > v.date_of_birth, { path: ['passport_issue_date'], message: 'Must be after the date of birth' })
  .refine((v) => v.passport_expiry > v.passport_issue_date, { path: ['passport_expiry'], message: 'Must be after the issue date' })
  .refine((v) => v.funding_source !== 'sponsor' || v.sponsor_details.trim() !== '', { path: ['sponsor_details'], message: 'Say who the sponsor is and how they are related to the applicant' })
  .refine((v) => v.previous_refusal !== 'yes' || v.refusal_details.trim() !== '', { path: ['refusal_details'], message: 'Say which country refused the visa, when, and the reason given' })

export type ApplicantValues = z.input<typeof applicantSchema>

export const emptyApplicant = {
  first_name: '', last_name: '', gender: '', email: '', phone: '', home_address: '', date_of_birth: '', place_of_birth: '', marital_status: '', nationality: '',
  occupation: '', employer: '', passport_number: '', passport_issuing_country: '', passport_issue_date: '', passport_expiry: '', travel_date: '', return_date: '',
  purpose: '', accommodation: '', funding_source: '', sponsor_details: '', previous_refusal: '', refusal_details: '', emergency_contact_name: '', emergency_contact_phone: '',
} as unknown as ApplicantValues

/** The form values of an existing application, for staff corrections. */
export function applicantValues(a: VisaApplication): ApplicantValues {
  const x = a.applicant
  const s = (v: string | null | undefined) => v ?? ''
  return {
    ...emptyApplicant,
    first_name: x.first_name, last_name: x.last_name, gender: s(x.gender), email: x.email, phone: s(x.phone), home_address: s(x.home_address),
    date_of_birth: s(x.date_of_birth), place_of_birth: s(x.place_of_birth), marital_status: s(x.marital_status), nationality: x.nationality,
    occupation: s(x.occupation), employer: s(x.employer), passport_number: s(x.passport_number), passport_issuing_country: s(x.passport_issuing_country),
    passport_issue_date: s(x.passport_issue_date), passport_expiry: s(x.passport_expiry), travel_date: s(a.travel_date), return_date: s(a.return_date),
    purpose: s(a.purpose), accommodation: s(a.accommodation), funding_source: s(a.funding_source), sponsor_details: s(a.sponsor_details),
    previous_refusal: a.previous_refusal === null ? '' : a.previous_refusal ? 'yes' : 'no', refusal_details: s(a.refusal_details),
    emergency_contact_name: s(x.emergency_contact_name), emergency_contact_phone: s(x.emergency_contact_phone),
  } as ApplicantValues
}

export function applicantPayload(v: ApplicantValues) {
  const orNull = (s: string) => (s.trim() === '' ? null : s.trim())
  return {
    ...v,
    phone: v.phone.trim(), return_date: orNull(v.return_date), purpose: v.purpose.trim(), marital_status: orNull(v.marital_status),
    employer: orNull(v.employer), accommodation: orNull(v.accommodation),
    sponsor_details: v.funding_source === 'sponsor' ? orNull(v.sponsor_details) : null,
    previous_refusal: v.previous_refusal === 'yes',
    refusal_details: v.previous_refusal === 'yes' ? orNull(v.refusal_details) : null,
    emergency_contact_name: orNull(v.emergency_contact_name), emergency_contact_phone: orNull(v.emergency_contact_phone),
    nationality: v.nationality.toUpperCase(), passport_issuing_country: v.passport_issuing_country.toUpperCase(),
    passport_number: v.passport_number.replace(/\s+/g, '').toUpperCase(),
  }
}
