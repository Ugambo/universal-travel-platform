import { countryName } from '../../lib/countries'
import type { VisaChecklistStatus, VisaDocumentStatus, VisaService, VisaStatus } from '../../lib/types'

type Tone = 'green' | 'yellow' | 'red' | 'gray' | 'blue'

export const visaTone: Record<VisaStatus, Tone> = {
  submitted: 'blue',
  under_review: 'blue',
  documents_required: 'yellow',
  processing: 'blue',
  approved: 'green',
  rejected: 'red',
  completed: 'gray',
  cancelled: 'gray',
}

export const GENDER_LABELS: Record<string, string> = { female: 'Female', male: 'Male', unspecified: 'X / unspecified' }
export const MARITAL_LABELS: Record<string, string> = { single: 'Single', married: 'Married', divorced: 'Divorced', widowed: 'Widowed', separated: 'Separated' }
export const FUNDING_LABELS: Record<string, string> = { self: 'I am paying', sponsor: 'A sponsor (family member, friend or host)', employer: 'My employer or school', other: 'Other' }

export const checklistTone: Record<VisaChecklistStatus, Tone> = { missing: 'gray', pending_review: 'yellow', accepted: 'green', rejected: 'red' }
export const checklistLabels: Record<VisaChecklistStatus, string> = { missing: 'Not provided', pending_review: 'Awaiting review', accepted: 'Accepted', rejected: 'Needs a new file' }

export const documentTone: Record<VisaDocumentStatus, Tone> = { pending_review: 'yellow', accepted: 'green', rejected: 'red' }
export const documentLabels: Record<VisaDocumentStatus, string> = { pending_review: 'Awaiting review', accepted: 'Accepted', rejected: 'Not accepted' }

/** What each status means for the applicant, in plain words. */
export const visaStatusHelp: Record<VisaStatus, string> = {
  submitted: 'Your application has been received. The agency will review it and your documents.',
  under_review: 'The agency is checking your application and documents.',
  documents_required: 'More documents are needed. Upload them below, then send the application back for review.',
  processing: 'Your application has been lodged with the authority. Processing times are set by the authority.',
  approved: 'The authority approved the visa.',
  rejected: 'The authority refused the visa. This decision was made by the authority, not by the agency.',
  completed: 'This application is closed.',
  cancelled: 'This application was cancelled.',
}

export const VISA_ORDER: VisaStatus[] = ['submitted', 'under_review', 'documents_required', 'processing', 'approved', 'rejected', 'completed', 'cancelled']

export function fileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

/** Mirrors the backend document rules so the customer hears about problems before uploading. */
export function documentProblem(file: File, maxKb: number, types: string[]): { text: string; vars: Record<string, string> } | null {
  const ext = file.name.split('.').pop()?.toLowerCase() ?? ''
  if (!types.includes(ext)) return { text: 'Use one of: {types}.', vars: { types: types.map((type) => type.toUpperCase()).join(', ') } }
  if (file.size > maxKb * 1024) return { text: 'The file is larger than {size}.', vars: { size: fileSize(maxKb * 1024) } }
  return null
}

/** Mirrors config platform.uploads.document_max_kb and VisaCatalog::DOCUMENT_MIMES. The server re-checks. */
export const DOCUMENT_TYPES = ['pdf', 'jpg', 'jpeg', 'png']
export const DOCUMENT_MAX_KB = 5120

export function serviceTitle(s: Pick<VisaService, 'country_code' | 'name'>): string {
  return `${countryName(s.country_code)} · ${s.name}`
}
