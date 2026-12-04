import { apiClient } from './client'
import type { Location, User } from '../types'

export interface JoinProgramSummary {
  id: number
  name: string
  venue: string | null
  poster_url?: string | null
  start_date: string | null
  end_date: string | null
  status: string
  chain_levels: string[] | null
}

export interface RegistrationQr {
  qr_data_uri: string
  join_url: string
  expires_at: string
}

export interface JoinSignupPayload {
  token: string
  first_name: string
  middle_name?: string
  last_name: string
  suffix?: string
  sex: 'Male' | 'Female' | ''
  birthdate?: string
  contact_number?: string
  email: string
  barangay: string
  city_municipality: string
  province: string
  region?: string
  lgu_income_class?: string
  educational_level?: string
  occupation?: string
  organization_affiliation?: string
  username: string
  password: string
  password_confirmation: string
}

export const joinApi = {
  /** Officer/Admin: the shareable sign-up QR code for a training program. */
  generateQr: (trainingProgramId: number, days = 30) =>
    apiClient
      .get<RegistrationQr>(`/training-programs/${trainingProgramId}/registration-qr`, { params: { days } })
      .then((r) => r.data),

  /** Public: the training a scanned link points at. */
  preview: (token: string) =>
    apiClient
      .get<{ training_program: JoinProgramSummary; educational_levels: string[] }>('/join', { params: { token } })
      .then((r) => r.data),

  /** Public: province / city list for the sign-up form. */
  locations: () => apiClient.get<Location[]>('/join/locations').then((r) => r.data),

  /** Public: official barangays of one city / municipality. */
  barangays: (locationId: number) =>
    apiClient.get<string[]>('/join/barangays', { params: { location_id: locationId } }).then((r) => r.data),

  /** Public: create the trainee account and register it for the training. */
  register: (payload: JoinSignupPayload) =>
    apiClient
      .post<{ token: string; user: User; training_program: JoinProgramSummary }>('/join/register', payload)
      .then((r) => r.data),

  /** Signed-in trainee: register an existing account through the link. */
  joinExisting: (token: string) =>
    apiClient
      .post<{ training_program: JoinProgramSummary; already_registered: boolean }>('/trainee/me/join', { token })
      .then((r) => r.data),
}
