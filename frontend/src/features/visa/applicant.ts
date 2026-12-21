import { z } from '../../lib/zod'

const date = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Choose a date')
const optDate = z.union([z.literal(''), date])
const today = () => new Date().toISOString().slice(0, 10)

/** Mirrors VisaApplicantRules on the server, which re-validates everything. */
export const applicantSchema = z.object({
  first_name: z.string().trim().min(1, 'Required').max(100),
  last_name: z.string().trim().min(1, 'Required').max(100),
  email: z.string().trim().email('Enter a valid e-mail address').max(255),
  phone: z.string().max(50),
  date_of_birth: date.refine((v) => v < today(), 'Must be in the past'),
  nationality: z.string().regex(/^[A-Za-z]{2}$/, 'Choose a nationality'),
  passport_number: z.string().trim().min(5, 'At least 5 characters').max(30).regex(/^[A-Za-z0-9 ]+$/, 'Letters and digits only'),
  passport_expiry: date.refine((v) => v > today(), 'The passport has expired'),
  travel_date: optDate.refine((v) => v === '' || v > today(), 'Must be in the future'),
  return_date: optDate,
  purpose: z.string().max(2000),
}).refine((v) => !v.return_date || !v.travel_date || v.return_date >= v.travel_date, { path: ['return_date'], message: 'Must be on or after the travel date' })

export type ApplicantValues = z.infer<typeof applicantSchema>

export const emptyApplicant: ApplicantValues = {
  first_name: '', last_name: '', email: '', phone: '', date_of_birth: '', nationality: '', passport_number: '', passport_expiry: '', travel_date: '', return_date: '', purpose: '',
}

export function applicantPayload(v: ApplicantValues) {
  const orNull = (s: string) => (s.trim() === '' ? null : s.trim())
  return {
    ...v,
    phone: orNull(v.phone), travel_date: orNull(v.travel_date), return_date: orNull(v.return_date), purpose: orNull(v.purpose),
    nationality: v.nationality.toUpperCase(), passport_number: v.passport_number.replace(/\s+/g, '').toUpperCase(),
  }
}
