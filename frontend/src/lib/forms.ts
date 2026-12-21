import { z } from './zod'
import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import { toApiError, type ApiErrorShape } from './api'

/**
 * Maps a Laravel 422 response onto react-hook-form fields (nested keys such as
 * "owner.email" map directly). Returns the normalised error for display.
 */
export function applyServerErrors<T extends FieldValues>(error: unknown, setError: UseFormSetError<T>): ApiErrorShape {
  const apiError = toApiError(error)
  for (const [field, messages] of Object.entries(apiError.fieldErrors)) {
    setError(field as Path<T>, { type: 'server', message: messages[0] })
  }
  return apiError
}

/** Converts empty strings to null so optional fields clear on the server. */
export function nullifyEmpty<T extends Record<string, unknown>>(values: T): T {
  return Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v === '' ? null : v])) as T
}

/** Mirrors the backend's default password rule (min 10, letters + numbers). */
export const passwordRule = z.string().min(10, 'At least 10 characters').regex(/[A-Za-z]/, 'Include a letter').regex(/[0-9]/, 'Include a number')
