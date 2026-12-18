import type { HotelStayDetails, RoomAvailability } from '../../lib/types'

export const boardLabels: Record<string, string> = {
  room_only: 'Room only', breakfast: 'Bed & breakfast', half_board: 'Half board', full_board: 'Full board', all_inclusive: 'All inclusive',
}
export const availabilityTone: Record<RoomAvailability, 'green' | 'yellow' | 'gray' | 'red'> = { available: 'green', limited: 'yellow', on_request: 'gray', sold_out: 'red' }

export function hotelStay(details: Record<string, unknown> | null | undefined): HotelStayDetails | null {
  if (!details || typeof details.check_in !== 'string' || typeof details.rooms !== 'number') return null
  return details as unknown as HotelStayDetails
}

/** Whole nights between two Y-m-d dates, or 0. */
export function nightsBetween(checkIn: string, checkOut: string): number {
  if (!checkIn || !checkOut) return 0
  const n = Math.round((Date.parse(`${checkOut}T00:00:00Z`) - Date.parse(`${checkIn}T00:00:00Z`)) / 86_400_000)
  return Number.isFinite(n) && n > 0 ? n : 0
}

/** Can `rooms` rooms of this category sleep the party? Mirrors the server rule. */
export function roomFits(room: { max_adults: number; max_children: number }, rooms: number, adults: number, children: number): boolean {
  return adults >= rooms && adults <= rooms * room.max_adults && adults + children <= rooms * (room.max_adults + room.max_children)
}
