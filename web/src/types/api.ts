export type ApiErrors = Record<string, string[] | string>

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

export interface Seat {
  id: number
  row_number: number
  seat_letter: string
  status: 'available' | 'held' | 'booked'
}

export interface Coach {
  coach_number: string
  class: Fare['class']
  seats: Seat[]
}

export interface SeatMap {
  schedule_id: number
  trip_code: string
  origin: {
    code: string
    name: string
    stop_order: number
  }
  destination: {
    code: string
    name: string
    stop_order: number
  }
  coaches: Coach[]
}

export interface BookingPassenger {
  name: string
  identity_type: 'ktp' | 'passport'
  identity_number: string
  seat: {
    coach_number: string
    row_number: number
    seat_letter: string
  }
}

export interface Booking {
  code: string
  schedule_id: number
  trip_code: string
  origin: {
    code: string
    name: string
    departure_at: string
  }
  destination: {
    code: string
    name: string
    arrival_at: string
  }
  class: Fare['class']
  status: 'pending_payment' | 'paid' | 'cancelled' | 'expired'
  total_price: number
  expires_at: string
  passengers: BookingPassenger[]
}

export interface Payment {
  provider: string
  method: 'virtual_account' | 'qris' | 'ewallet'
  payment_code: string
  amount: number
  status: 'pending' | 'paid'
  paid_at: string | null
}

export interface Ticket {
  code: string
  qr_payload: string
  status: 'issued' | 'used'
  used_at: string | null
  seat: {
    coach_number: string
    row_number: number
    seat_letter: string
  }
  passenger_name: string
  booking_code: string
  class: Fare['class']
  trip_code: string
  train_name: string
  origin: {
    code: string
    name: string
    departure_at: string
  }
  destination: {
    code: string
    name: string
    arrival_at: string
  }
}

export interface Pagination {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface BookingPage {
  items: Booking[]
  pagination: Pagination
}

export interface BookingSelection {
  schedule_id: number
  origin: string
  destination: string
  class: Fare['class']
  fare: number
  trip_code: string
  train_name: string
  departure_at: string
  arrival_at: string
}

export interface PassengerRouteState {
  selection: BookingSelection
  selectedSeats: Seat[]
}
