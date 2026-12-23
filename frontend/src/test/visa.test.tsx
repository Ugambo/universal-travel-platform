import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { AgencyContext, Customer, Session, Site, VisaApplication, VisaOptions, VisaService } from '../lib/types'
import { agencySite, customerSession, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})
afterEach(() => vi.restoreAllMocks())

const DISCLAIMER = 'Visa decisions are made solely by the relevant government authority, embassy or consulate, not by the travel agency.'
const site = agencySite as Extract<Site, { kind: 'agency' }>
const service = (o: Partial<VisaService> = {}): VisaService => ({
  id: 4, name: 'UK Standard Visitor Visa', slug: 'uk-visitor', country_code: 'GB', visa_category: 'tourist', visa_category_label: 'Tourist / visitor',
  short_description: 'Help with UK visitor visas.', description: null,
  requirements: [{ label: 'Passport bio page', description: null, required: true }, { label: 'Bank statements', description: 'Last 6 months.', required: true }],
  processing_time: 'Usually 3 weeks', validity: '6 months', entry_type: 'multiple', entry_type_label: 'Multiple entry', max_stay: null,
  passport_validity_months: null, service_fee: '150.00', government_fee: '127.00', currency: 'USD', important_notes: null, is_featured: false, disclaimer: DISCLAIMER, ...o,
})
const application = (o: Partial<VisaApplication> = {}): VisaApplication => ({
  reference: 'VA-2612-ABC234', status: 'documents_required', status_label: 'Documents required', destination_country: 'GB', visa_category: 'tourist', visa_category_label: 'Tourist / visitor',
  service: { name: 'UK Standard Visitor Visa', slug: 'uk-visitor', country_code: 'GB', visa_category: 'tourist', processing_time: 'Usually 3 weeks', validity: null, entry_type: null, service_fee: '150.00', government_fee: '127.00', currency: 'USD', requirements: service().requirements, current_slug: 'uk-visitor' },
  applicant: {
    first_name: 'Ada', last_name: 'Customer', gender: 'female', gender_label: 'Female', email: 'ada@example.test', phone: '+234 803 000 0000', home_address: '12 Kofar Soro Road, Katsina',
    occupation: 'Teacher', employer: null, date_of_birth: '1990-04-12', place_of_birth: 'Katsina, Nigeria', marital_status: null, marital_status_label: null, nationality: 'NG',
    passport_number: 'A12345678', passport_issuing_country: 'NG', passport_issue_date: '2024-01-01', passport_expiry: '2030-01-01', emergency_contact_name: null, emergency_contact_phone: null,
  },
  travel_date: '2027-05-01', return_date: null, purpose: 'Holiday.', accommodation: null, funding_source: 'self', funding_source_label: 'The applicant', sponsor_details: null,
  previous_refusal: false, refusal_details: null, submitted_at: '2026-12-20T10:00:00Z', decided_at: null, completed_at: null, cancelled_at: null,
  created_at: '2026-12-20T10:00:00Z', updated_at: '2026-12-20T10:00:00Z', disclaimer: DISCLAIMER, documents_count: 1,
  documents: [{ id: 31, requirement: 'Passport bio page', source: 'upload', original_name: 'passport.pdf', mime_type: 'application/pdf', size: 120000, uploaded_by_type: 'customer', uploaded_by_name: null, status: 'accepted', review_note: null, reviewed_at: '2026-12-20T11:00:00Z', reviewed_by_name: null, created_at: '2026-12-20T10:05:00Z', can_remove: false }],
  history: [
    { id: 1, from_status: null, to_status: 'submitted', to_label: 'Submitted', actor_type: 'customer', actor_name: null, note: null, created_at: '2026-12-20T10:00:00Z' },
    { id: 2, from_status: 'submitted', to_status: 'documents_required', to_label: 'Documents required', actor_type: 'staff', actor_name: null, note: 'Please add 6 months of bank statements.', created_at: '2026-12-20T11:00:00Z' },
  ],
  can_upload: true, can_withdraw: true, can_resubmit: true, ...o,
})
const publicSite = () => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [401, { message: 'Unauthenticated.' }])
const customer = () => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [200, { data: customerSession() }])

describe('public visa pages', () => {
  it('lists published visa services with fees and the authority disclaimer', async () => {
    publicSite().on('GET /visa', [200, { data: [service()], meta: { current_page: 1, last_page: 1, per_page: 24, total: 1, categories: { tourist: 'Tourist / visitor' }, countries: ['GB'], disclaimer: DISCLAIMER } }])
    renderApp('/visa')
    const card = await screen.findByRole('link', { name: /UK Standard Visitor Visa/ })
    expect(card).toHaveAttribute('href', '/visa/uk-visitor')
    expect(within(card).getByText(/150\.00/)).toBeInTheDocument()
    expect(screen.getByRole('note', { name: 'Who decides visa applications' })).toHaveTextContent('not by the travel agency')
    expect(screen.getByRole('option', { name: 'United Kingdom' })).toBeInTheDocument()
  })

  it('shows requirements and processing information and starts an application', async () => {
    publicSite().on('GET /visa/uk-visitor', [200, { data: service() }])
    renderApp('/visa/uk-visitor')
    expect(await screen.findByRole('heading', { name: 'UK Standard Visitor Visa' })).toBeInTheDocument()
    expect(screen.getByText('Bank statements')).toBeInTheDocument()
    expect(screen.getByText('Usually 3 weeks')).toBeInTheDocument()
    expect(screen.getByText(/127\.00.*indicative/)).toBeInTheDocument()
    expect(screen.getByRole('note', { name: 'Who decides visa applications' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Start an application' })).toHaveAttribute('href', '/account/visa/new?service=uk-visitor')
  })

  it('sends visa requests from the generic booking page to the visa services', async () => {
    publicSite().on('GET /visa', [200, { data: [], meta: { current_page: 1, last_page: 1, per_page: 24, total: 0, categories: {}, countries: [], disclaimer: DISCLAIMER } }])
    renderApp('/book?service=visa_assistance')
    expect(await screen.findByText('No visa services listed yet')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Contact the agency' })).toHaveAttribute('href', '/contact?service=visa_assistance')
  })
})

describe('customer visa applications', () => {
  const profile = { id: 2, reference: 'CU-1', first_name: 'Ada', last_name: 'Customer', full_name: 'Ada Customer', email: 'ada@example.test', phone: null, date_of_birth: '1990-04-12', nationality: 'NG', passport_number: 'A12345678', passport_expiry: '2030-01-01' } as unknown as Customer

  it('prefills from the profile, requires the confirmation and submits a clean payload', async () => {
    const server = customer().on('GET /visa/uk-visitor', [200, { data: service() }]).on('GET /customer/profile', [200, { data: profile }])
      .on('POST /customer/visa-applications', [201, { data: application({ status: 'submitted', status_label: 'Submitted', documents: [], history: [] }) }])
      .on('GET /customer/visa-applications/VA-2612-ABC234', [200, { data: application({ status: 'submitted', status_label: 'Submitted', documents: [], history: [] }) }])
    renderApp('/account/visa/new?service=uk-visitor')
    const form = await screen.findByRole('form', { name: 'Visa application' })
    await waitFor(() => expect(within(form).getByLabelText(/First name/)).toHaveValue('Ada'))
    expect(within(form).getByLabelText(/Passport number/)).toHaveValue('A12345678')
    const submit = within(form).getByRole('button', { name: 'Submit application' })
    expect(submit).toBeDisabled()
    expect(within(form).getByLabelText(/Issuing country/)).toHaveValue('NG')
    await userEvent.click(within(form).getByRole('checkbox', { name: /decision on this visa is made by the authority/ }))
    // The fuller form: what is still empty is flagged before anything is sent.
    await userEvent.click(submit)
    expect(await within(form).findByText('Choose one', { selector: '#refusal-error' })).toBeInTheDocument()
    expect(server.calls.some((c) => c.method === 'POST')).toBe(false)

    await userEvent.selectOptions(within(form).getByLabelText(/Sex/), 'female')
    await userEvent.type(within(form).getByLabelText(/Place of birth/), 'Katsina, Nigeria')
    await userEvent.type(within(form).getByLabelText(/Date of issue/), '2024-01-10')
    await userEvent.type(within(form).getByLabelText(/^Phone/), '+234 803 000 0000')
    await userEvent.type(within(form).getByLabelText(/Home address/), '12 Kofar Soro Road, Katsina')
    await userEvent.type(within(form).getByLabelText(/Occupation/), 'Teacher')
    await userEvent.type(within(form).getByLabelText(/Planned travel date/), '2027-05-01')
    await userEvent.type(within(form).getByLabelText(/Purpose/), 'Holiday')
    await userEvent.selectOptions(within(form).getByLabelText(/Who is paying/), 'sponsor')
    await userEvent.click(within(form).getByRole('radio', { name: 'Yes' }))
    await userEvent.click(submit)
    expect(await within(form).findByText('Say who the sponsor is and how they are related to the applicant')).toBeInTheDocument()
    expect(within(form).getByText('Say which country refused the visa, when, and the reason given')).toBeInTheDocument()
    await userEvent.type(within(form).getByLabelText(/^Sponsor/), 'My brother, Musa Bello')
    await userEvent.click(within(form).getByRole('radio', { name: 'No' }))
    expect(within(form).queryByLabelText(/Details of the refusal/)).not.toBeInTheDocument()
    await userEvent.click(submit)

    expect(await screen.findByRole('heading', { name: 'UK Standard Visitor Visa' })).toBeInTheDocument()
    const body = server.calls.find((c) => c.method === 'POST' && c.url === '/customer/visa-applications')!.body as Record<string, unknown>
    expect(body).toMatchObject({
      visa_service: 'uk-visitor', first_name: 'Ada', gender: 'female', nationality: 'NG', passport_issuing_country: 'NG', passport_issue_date: '2024-01-10',
      passport_number: 'A12345678', purpose: 'Holiday', travel_date: '2027-05-01', return_date: null, phone: '+234 803 000 0000', funding_source: 'sponsor',
      sponsor_details: 'My brother, Musa Bello', previous_refusal: false, refusal_details: null, marital_status: null, employer: null,
    })
  })

  it('blocks an expired passport before sending', async () => {
    const server = customer().on('GET /visa/uk-visitor', [200, { data: service() }]).on('GET /customer/profile', [200, { data: { ...profile, passport_expiry: '2020-01-01' } }])
    renderApp('/account/visa/new?service=uk-visitor')
    const form = await screen.findByRole('form', { name: 'Visa application' })
    await waitFor(() => expect(within(form).getByLabelText(/First name/)).toHaveValue('Ada'))
    await userEvent.click(within(form).getByRole('checkbox', { name: /made by the authority/ }))
    await userEvent.click(within(form).getByRole('button', { name: 'Submit application' }))
    expect(await within(form).findByText('The passport has expired')).toBeInTheDocument()
    expect(server.calls.some((c) => c.method === 'POST')).toBe(false)
  })

  it('shows the checklist and reuses the passport data page from the profile', async () => {
    const checklist = (status: 'missing' | 'pending_review') => [
      { label: 'Passport bio page', description: null, required: true, kind: 'passport_data_page' as const, status, documents_count: status === 'missing' ? 0 : 1 },
      { label: 'Bank statements', description: 'Last 6 months.', required: true, kind: 'other' as const, status: 'missing' as const, documents_count: 0 },
      { label: 'Hotel booking', description: null, required: false, kind: 'other' as const, status: 'missing' as const, documents_count: 0 },
    ]
    const before = application({ status: 'submitted', status_label: 'Submitted', documents: [], checklist: checklist('missing'), profile_documents: { passport_photo: false, passport_data_page: true } })
    const after = application({
      status: 'submitted', status_label: 'Submitted', checklist: checklist('pending_review'), profile_documents: { passport_photo: false, passport_data_page: true },
      documents: [{ ...application().documents![0], id: 40, source: 'profile', status: 'pending_review', original_name: 'Passport data page.jpg', can_remove: true }],
    })
    const server = customer().on('GET /customer/visa-applications/VA-2612-ABC234', [200, { data: before }])
      .on('POST /customer/visa-applications/VA-2612-ABC234/documents/from-profile', [200, { data: after }])
    renderApp('/account/visa/VA-2612-ABC234')

    const list = await screen.findByRole('list', { name: 'Document checklist' })
    expect(screen.getByText('0 of 2 required documents provided')).toBeInTheDocument()
    const passport = within(list).getByText('Passport bio page').closest('li') as HTMLElement
    const bank = within(list).getByText('Bank statements').closest('li') as HTMLElement
    expect(within(bank).queryByRole('button', { name: 'Use the one from my profile' })).not.toBeInTheDocument()
    expect(within(bank).getByLabelText('Upload a file for Bank statements')).toBeInTheDocument()
    await userEvent.click(within(passport).getByRole('button', { name: 'Use the one from my profile' }))

    expect(await screen.findByText('Passport bio page added from the profile')).toBeInTheDocument()
    expect(server.calls.find((c) => c.url.endsWith('/documents/from-profile'))!.body).toEqual({ type: 'passport_data_page' })
    expect(screen.getByText('1 of 2 required documents provided')).toBeInTheDocument()
    expect(within(passport).getByText('Awaiting review')).toBeInTheDocument()
    expect(screen.getByText(/From the profile/)).toBeInTheDocument()
  })

  it('shows the details entered and the passport validity rule when applying', async () => {
    customer().on('GET /visa/uk-visitor', [200, { data: service({ passport_validity_months: 6, requirements: [{ label: 'Passport bio page', description: null, required: true, kind: 'passport_data_page' }, { label: 'Bank statements', description: null, required: true, kind: 'other' }] }) }])
      .on('GET /customer/profile', [200, { data: { ...profile, documents: { passport_photo: null, passport_data_page: { mime_type: 'image/jpeg', size: 1, uploaded_by: 'customer', uploaded_at: '2026-12-20T10:00:00Z', version: 'a' } } } }])
    renderApp('/account/visa/new?service=uk-visitor')
    expect(await screen.findByText('Your passport must be valid for at least 6 months after your return date.')).toBeInTheDocument()
    expect(screen.getByText('For this visa the passport must be valid for at least 6 months after your return date.')).toBeInTheDocument()
    // The server sends each requirement's kind; the passport data page on the profile is pointed out, the bank statements are not.
    expect(screen.getAllByText(/On file in your profile/)).toHaveLength(1)
  })

  it('shows what the agency asked for, uploads a document and sends the application back for review', async () => {
    const uploaded = application({ documents: [...application().documents!, { id: 32, requirement: 'Bank statements', source: 'upload', original_name: 'statement.pdf', mime_type: 'application/pdf', size: 2048, uploaded_by_type: 'customer', uploaded_by_name: null, status: 'pending_review', review_note: null, reviewed_at: null, reviewed_by_name: null, created_at: '2026-12-21T09:00:00Z', can_remove: true }] })
    const server = customer().on('GET /customer/visa-applications/VA-2612-ABC234', [200, { data: application() }])
      .on('POST /customer/visa-applications/VA-2612-ABC234/documents', [200, { data: uploaded }])
      .on('POST /customer/visa-applications/VA-2612-ABC234/resubmit', [200, { data: application({ status: 'under_review', status_label: 'Under review', can_resubmit: false }) }])
    renderApp('/account/visa/VA-2612-ABC234')

    expect(await screen.findByText('Agency note: Please add 6 months of bank statements.')).toBeInTheDocument()
    await userEvent.selectOptions(screen.getByLabelText('Document for'), 'Bank statements')
    const tooBig = new File(['x'], 'statement.exe', { type: 'application/x-msdownload' })
    await userEvent.upload(screen.getByLabelText(/^File/), tooBig, { applyAccept: false })
    await userEvent.click(screen.getByRole('button', { name: 'Upload document' }))
    expect(await screen.findByText(/Use one of: PDF/)).toBeInTheDocument()

    await userEvent.upload(screen.getByLabelText(/^File/), new File(['%PDF'], 'statement.pdf', { type: 'application/pdf' }))
    await userEvent.click(screen.getByRole('button', { name: 'Upload document' }))
    expect(await screen.findByText('statement.pdf')).toBeInTheDocument()
    const upload = server.calls.find((c) => c.url.endsWith('/documents') && c.method === 'POST')!.body as FormData
    expect(upload.get('requirement')).toBe('Bank statements')
    expect((upload.get('file') as File).name).toBe('statement.pdf')
    expect(screen.getByRole('button', { name: 'Remove statement.pdf' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Remove passport.pdf' })).toBeNull()

    await userEvent.click(screen.getByRole('button', { name: 'Send for review' }))
    expect(await screen.findAllByText('Under review')).not.toHaveLength(0)
    expect(screen.queryByRole('button', { name: 'Send for review' })).toBeNull()
  })

  it('links to the fee payment the agency requested', async () => {
    customer().on('GET /customer/visa-applications/VA-2612-ABC234', [200, { data: application({ fee_booking: { reference: 'BK-2612-FEE001', status: 'awaiting_payment', status_label: 'Awaiting payment', payment_status: 'unpaid', currency: 'USD', total: '280.00', amount_paid: '0.00', outstanding: '280.00' } }) }])
    renderApp('/account/visa/VA-2612-ABC234')
    expect(await screen.findByRole('link', { name: 'Pay fees' })).toHaveAttribute('href', '/account/bookings/BK-2612-FEE001')
    expect(screen.getAllByText(/280\.00/).length).toBeGreaterThan(0)
  })

  it('is not in the account menu when the agency does not offer visa assistance', async () => {
    const noVisa: Site = { ...site, services: site.services.filter((s) => s.key !== 'visa_assistance') }
    fakeServer().on('GET /site', [200, { data: noVisa }]).on('GET /auth/me', [200, { data: customerSession() }])
      .on('GET /customer/bookings', [200, { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }])
    renderApp('/account/bookings')
    const nav = await screen.findByRole('navigation', { name: 'Account' })
    expect(within(nav).queryByText('Visa applications')).toBeNull()
  })
})

describe('agency visa administration', () => {
  const permissions = ['visa.manage', 'services.manage', 'customers.view', 'customers.view_sensitive']
  const staffSession: Session = {
    user: { id: 3, type: 'staff', name: 'Tunde Travel', email: 'tunde@alpha.test', phone: null, status: 'active', email_verified: true, last_login_at: null, created_at: '' },
    platform_permissions: [], customer_agency: null,
    memberships: [{ agency: { uuid: 'agency-a', name: 'Alpha Travel', slug: 'alpha', status: 'active' }, role: { key: 'booking_officer', name: 'Booking Officer' }, permissions }],
  }
  const context = (perms = permissions) => ({
    agency: { uuid: 'agency-a', slug: 'alpha', name: 'Alpha Travel', status: 'active', default_currency: 'USD', timezone: 'Africa/Lagos', country_code: 'NG' },
    role: { key: 'booking_officer', name: 'Booking Officer' }, permissions: perms,
    subscription: { status: 'active', billing_cycle: 'monthly', starts_at: null, ends_at: null, plan: null }, services: site.services, settings: site.settings,
  }) as unknown as AgencyContext
  const options: VisaOptions = {
    categories: { tourist: 'Tourist / visitor', business: 'Business' }, entry_types: { single: 'Single entry', multiple: 'Multiple entry' },
    statuses: { submitted: 'Submitted', under_review: 'Under review', documents_required: 'Documents required', processing: 'Processing', approved: 'Approved', rejected: 'Rejected', completed: 'Completed', cancelled: 'Cancelled' },
    transitions: {} as VisaOptions['transitions'], note_required: ['documents_required', 'rejected', 'cancelled'], document_types: ['pdf', 'jpg', 'jpeg', 'png'], document_max_kb: 5120, max_documents: 30, disclaimer: DISCLAIMER, requirement_kinds: { passport_data_page: 'Passport data page', passport_photo: 'Passport photo', other: 'Other document' }, common_requirements: [],
  }
  const staff = (perms = permissions) => fakeServer().on('GET /site', [200, { data: site }]).on('GET /auth/me', [200, { data: staffSession }]).on('GET /agency/context', [200, { data: context(perms) }])
    .on('GET /agency/visa-options', [200, { data: options }]).on('GET /agency/staff', [200, { data: [] }])
  const staffView = (o: Partial<VisaApplication> = {}) => application({ id: 9, status: 'under_review', status_label: 'Under review', can_withdraw: undefined, can_resubmit: undefined, next_statuses: ['documents_required', 'processing', 'rejected', 'cancelled'], customer: { id: 2, reference: 'CU-1', full_name: 'Ada Customer' }, assigned_to: null, assignee: null, internal_notes: null, passport_visible: true, ...o })

  it('requires a note before asking for documents, and labels decisions as the authority\'s', async () => {
    const server = staff().on('GET /agency/visa-applications/VA-2612-ABC234', [200, { data: staffView() }])
      .on('POST /agency/visa-applications/VA-2612-ABC234/status', (req) => [200, { data: staffView({ status: (req.body as { status: VisaApplication['status'] }).status, status_label: 'Documents required', next_statuses: ['under_review', 'cancelled'] }) }])
    renderApp('/admin/visa/applications/VA-2612-ABC234')
    const status = await screen.findByLabelText('New status')
    expect(within(status).getByRole('option', { name: 'Refused by the authority' })).toBeInTheDocument()
    await userEvent.selectOptions(status, 'rejected')
    expect(screen.getByText(/Record a decision only once the authority has issued it/)).toBeInTheDocument()
    await userEvent.selectOptions(status, 'documents_required')
    const button = screen.getByRole('button', { name: 'Update status' })
    expect(button).toBeDisabled()
    await userEvent.type(screen.getByLabelText(/^Note to the applicant/), 'Add bank statements.')
    await userEvent.click(button)
    await waitFor(() => expect(server.calls.some((c) => c.url.endsWith('/status'))).toBe(true))
    expect(server.calls.find((c) => c.url.endsWith('/status'))!.body).toEqual({ status: 'documents_required', note: 'Add bank statements.' })
  })

  it('reviews a document, requiring a reason to reject it', async () => {
    const server = staff().on('GET /agency/visa-applications/VA-2612-ABC234', [200, { data: staffView({ documents: [{ ...application().documents![0], status: 'pending_review' }] }) }])
      .on('PUT /agency/visa-applications/VA-2612-ABC234/documents/31', [200, { data: staffView() }])
    renderApp('/admin/visa/applications/VA-2612-ABC234')
    await userEvent.click(await screen.findByRole('button', { name: 'Review' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.selectOptions(within(dialog).getByLabelText('Result'), 'rejected')
    expect(within(dialog).getByRole('button', { name: 'Save review' })).toBeDisabled()
    await userEvent.type(within(dialog).getByLabelText(/Note to the applicant/), 'Scan is blurred.')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save review' }))
    await waitFor(() => expect(server.calls.find((c) => c.method === 'PUT')?.body).toEqual({ status: 'rejected', note: 'Scan is blurred.' }))
  })

  it('requests the fees as a quotation the customer pays online', async () => {
    const fee = { reference: 'BK-2612-FEE001', status: 'quotation_sent' as const, status_label: 'Quotation sent', payment_status: 'unpaid', currency: 'USD', total: '0.00', amount_paid: '0.00', outstanding: '0.00' }
    const server = staff([...permissions, 'quotations.manage']).on('GET /agency/visa-applications/VA-2612-ABC234', [200, { data: staffView() }])
      .on('POST /agency/visa-applications/VA-2612-ABC234/fee-request', [200, { data: staffView({ fee_booking: fee }) }])
    renderApp('/admin/visa/applications/VA-2612-ABC234')

    await userEvent.click(await screen.findByRole('button', { name: 'Request payment' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText(/Service fee/)).toHaveValue('150.00')
    await userEvent.clear(within(dialog).getByLabelText(/Government/))
    await userEvent.type(within(dialog).getByLabelText(/Government/), '130')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Send quotation' }))

    expect(await screen.findByRole('link', { name: 'BK-2612-FEE001' })).toHaveAttribute('href', '/admin/bookings/BK-2612-FEE001')
    expect(server.calls.find((c) => c.url.endsWith('/fee-request'))!.body).toEqual({ service_fee: '150.00', government_fee: '130', notes: null })
  })

  it('does not offer a fee request without permission to send quotations', async () => {
    staff(['visa.manage']).on('GET /agency/visa-applications/VA-2612-ABC234', [200, { data: staffView() }])
    renderApp('/admin/visa/applications/VA-2612-ABC234')
    expect(await screen.findByRole('heading', { name: 'Fees when applied' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Request payment' })).toBeNull()
  })

  it('hides downloads and editing when the passport is masked for the viewer', async () => {
    staff(['visa.manage']).on('GET /agency/visa-applications/VA-2612-ABC234', [200, { data: staffView({ passport_visible: false, applicant: { ...application().applicant, passport_number: '••••678' } }) }])
    renderApp('/admin/visa/applications/VA-2612-ABC234')
    expect(await screen.findByText('••••678')).toBeInTheDocument()
    expect(screen.getByText(/documents cannot be opened/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Download passport.pdf' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Edit' })).toBeNull()
  })

  it('creates a visa service with its document requirements', async () => {
    const server = staff().on('POST /agency/visa-services', (req) => [201, { data: { ...service(), ...(req.body as object), id: 12, status: 'draft', updated_at: '2026-12-21T10:00:00Z' } }])
      .on('GET /agency/visa-services/12', [200, { data: { ...service(), id: 12, status: 'draft', updated_at: '2026-12-21T10:00:00Z' } }])
    renderApp('/admin/visa/services/new')
    const form = await screen.findByRole('form', { name: 'Visa service' })
    await userEvent.type(within(form).getByLabelText(/^Name/), 'Schengen Visa (France)')
    await userEvent.selectOptions(within(form).getByLabelText(/Destination country/), 'FR')
    await userEvent.type(within(form).getByLabelText(/Your service fee/), '90')
    await userEvent.type(within(form).getByLabelText(/Passport validity needed/), '6')
    await userEvent.click(within(form).getByRole('button', { name: 'Add requirement' }))
    await userEvent.type(within(within(form).getByRole('listitem', { name: 'Requirement 3' })).getByLabelText(/^Document/), 'Travel insurance certificate')
    await userEvent.click(within(form).getByRole('button', { name: 'Create visa service' }))

    await waitFor(() => expect(server.calls.some((c) => c.method === 'POST' && c.url === '/agency/visa-services')).toBe(true))
    const body = server.calls.find((c) => c.method === 'POST' && c.url === '/agency/visa-services')!.body as Record<string, unknown>
    expect(body).toMatchObject({ name: 'Schengen Visa (France)', country_code: 'FR', visa_category: 'tourist', service_fee: '90', government_fee: null, status: 'draft' })
    expect(body.passport_validity_months).toBe(6)
    expect(body.requirements).toEqual([
      { label: 'Passport data page', description: 'A clear scan of the page with your photo and personal details.', required: true, kind: 'passport_data_page' },
      { label: 'Passport photo', description: 'A recent colour photo on a plain light background, to the size the embassy asks for.', required: true, kind: 'passport_photo' },
      { label: 'Travel insurance certificate', description: null, required: true, kind: 'other' },
    ])
  })
})
