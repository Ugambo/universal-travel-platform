import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it } from 'vitest'
import type { Booking, SavedTraveller } from '../lib/types'
import { agencySite, customerSession, fakeServer } from './server'
import { renderApp } from './renderApp'

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

const musa: SavedTraveller = {
  id: 7, title: 'Mr', first_name: 'Musa', last_name: 'Bello', relationship: 'Spouse', date_of_birth: '1988-01-15', gender: 'male', nationality: 'NG',
  has_passport: true, passport_number: '•••••543', passport_expiry: '2030-05-01',
}

const REF = 'BK-2612-SAVE01'
const booking = (overrides: Partial<Booking> = {}): Booking => ({
  reference: REF, status: 'awaiting_payment', status_label: 'Awaiting payment', payment_status: 'unpaid', service_key: 'tour_packages', package_title: 'Dubai City Break',
  destination_text: 'Dubai', travel_date: '2027-02-01', return_date: null, adults: 2, children: 0, infants: 0, special_requests: null, currency: 'NGN', subtotal: '0.00', taxes: '0.00',
  fees: '0.00', discount: '0.00', total: '0.00', amount_paid: '0.00', amount_refunded: '0.00', outstanding: '0.00', deposit_amount: null, deposit_met: false, invoice_number: null,
  contact_name: 'Amina Bello', contact_email: 'amina@example.test', contact_phone: null, can_edit_travellers: true, confirmed_at: null, cancelled_at: null, cancellation_reason: null,
  created_at: '2026-12-18T09:00:00Z', updated_at: '2026-12-18T09:00:00Z', travellers: [], history: [], quotations: [], payments: [], refunds: [], allowed_transitions: [],
  ...overrides,
})
const customer = () => fakeServer().on('GET /site', [200, { data: agencySite }]).on('GET /auth/me', [200, { data: customerSession() }])

describe('saved travellers', () => {
  it('lists, adds and removes saved travellers without ever showing a full passport number', async () => {
    let list = [musa]
    const server = customer()
      .on('GET /customer/travellers', () => [200, { data: list }])
      .on('POST /customer/travellers', (req) => {
        const body = req.body as Partial<SavedTraveller>
        list = [...list, { ...musa, ...body, id: 8, has_passport: false, passport_number: null } as SavedTraveller]
        return [201, { data: list[1] }]
      })
      .on('DELETE /customer/travellers/7', () => { list = list.filter((t) => t.id !== 7); return [200, { message: 'Traveller removed.' }] })
    renderApp('/account/travellers')

    expect(await screen.findByText(/passport •••••543/)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Add traveller' }))
    const dialog = await screen.findByRole('dialog')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(await within(dialog).findAllByText('Required')).toHaveLength(2)
    await userEvent.type(within(dialog).getByLabelText(/First name/), 'Zainab')
    await userEvent.type(within(dialog).getByLabelText(/Last name/), 'Bello')
    await userEvent.type(within(dialog).getByLabelText(/Relationship/), 'Daughter')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('Zainab Bello', { exact: false })).toBeInTheDocument()
    const post = server.calls.find((c) => c.method === 'POST' && c.url === '/customer/travellers')!
    expect(post.body).toMatchObject({ first_name: 'Zainab', last_name: 'Bello', relationship: 'Daughter', passport_number: null })

    await userEvent.click(screen.getAllByRole('button', { name: 'Remove' })[0])
    await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Remove' }))
    await waitFor(() => expect(screen.queryByText(/passport •••••543/)).toBeNull())
  })

  it('fills a booking traveller from a saved one and leaves the passport for the server to copy', async () => {
    const server = customer()
      .on(`GET /customer/bookings/${REF}`, [200, { data: booking() }])
      .on(`GET /customer/bookings/${REF}/payment-options`, [200, { data: { payable: false, in_progress: false, currency: 'NGN', outstanding: '0.00', options: [], gateways: [], bank_transfer_instructions: null } }])
      .on('GET /customer/travellers', [200, { data: [musa] }])
      .on(`PUT /customer/bookings/${REF}/travellers`, [200, { data: booking() }])
    renderApp(`/account/bookings/${REF}`)

    await userEvent.click(await screen.findByRole('button', { name: 'Edit' }))
    await userEvent.selectOptions(await screen.findByLabelText('Fill from saved traveller'), 'Musa Bello (Spouse)')
    expect(screen.getByLabelText(/First name/)).toHaveValue('Musa')
    expect(screen.getByLabelText(/Passport number/)).toHaveValue('')
    expect(screen.getByLabelText(/Passport number/)).toHaveAttribute('placeholder', '•••••543')
    await userEvent.click(screen.getByRole('checkbox', { name: /Also save these travellers/ }))
    await userEvent.click(screen.getByRole('button', { name: 'Save travellers' }))

    await waitFor(() => expect(server.calls.some((c) => c.method === 'PUT')).toBe(true))
    const put = server.calls.find((c) => c.method === 'PUT')!.body as { travellers: Record<string, unknown>[]; save_to_profile: boolean }
    expect(put.save_to_profile).toBe(true)
    expect(put.travellers[0]).toMatchObject({ saved_traveller_id: 7, first_name: 'Musa', last_name: 'Bello', date_of_birth: '1988-01-15', nationality: 'NG' })
    expect(put.travellers[0]).not.toHaveProperty('passport_number')
  })
})
