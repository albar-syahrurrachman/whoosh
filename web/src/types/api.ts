export type ApiErrors = Record<string, string[]>

export interface ApiEnvelope<T> {
  success: boolean
  message: string
  data: T
  errors?: ApiErrors
}

export interface Station {
  id: number
  code: string
  name: string
  city: string
  line_order: number
  is_active: boolean
}

export interface Fare {
  class: 'first' | 'business' | 'premium_economy'
  price: number
}

export interface ScheduleResult {
  schedule_id: number
  trip_code: string
  train: {
    code: string
    name: string
  }
  origin: {
    code: string
    name: string
  }
  destination: {
    code: string
    name: string
  }
  departure_at: string
  arrival_at: string
  duration_minutes: number
  fares: Fare[]
}

export interface AuthUser {
  id: number
  name: string
  email: string
  role: string
}

export interface AuthData {
  user: AuthUser
  token: string
  token_type: string
}
