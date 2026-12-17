import { useMutation } from '@tanstack/react-query'
import { useMemo, useState, type FormEvent } from 'react'
import { Navigate, useLocation, useNavigate } from 'react-router-dom'
import { ApiErrorNotice } from '../components/ApiErrorNotice'
import { usePageTitle } from '../hooks/usePageTitle'
import { apiFetch, ApiError } from '../lib/api'
import { classLabel, formatCurrency } from '../lib/format'
import type {
  Booking,
  PassengerRouteState,
} from '../types/api'

interface PassengerForm {
  seat_id: number
  name: string
  identity_type: 'ktp' | 'passport'
  identity_number: string
}

export function PassengersPage() {
  const location = useLocation()
  const navigate = useNavigate()
  const state = location.state as PassengerRouteState | null
  const selection = state?.selection
  const selectedSeats = state?.selectedSeats || []
  const [clientRequestId] = useState(() => crypto.randomUUID())
  const [passengers, setPassengers] = useState<PassengerForm[]>(() =>
    selectedSeats.map((seat) => ({
      seat_id: seat.id,
      name: '',
      identity_type: 'ktp',
      identity_number: '',
    })),
  )
  const [localErrors, setLocalErrors] = useState<Record<string, string>>({})

  usePageTitle(selection ? `Data Penumpang - WHOOSH` : 'Data Penumpang - WHOOSH')

  const bookingMutation = useMutation({
    mutationFn: async (payload: {
      schedule_id: number
      origin: string
      destination: string
      class: PassengerRouteState['selection']['class']
      client_request_id: string
      passengers: PassengerForm[]
    }) => (await apiFetch<Booking>('/bookings', {
      method: 'POST',
      body: JSON.stringify(payload),
    })).data,
  })

  const total = useMemo(
    () => selection ? selection.fare * selectedSeats.length : 0,
    [selection, selectedSeats.length],
  )

  if (!selection || selectedSeats.length === 0) {
    return <Navigate to="/" replace />
  }

  const updatePassenger = (
    index: number,
    field: keyof PassengerForm,
    value: string | number,
  ) => {
    setPassengers((items) =>
      items.map((item, itemIndex) =>
        itemIndex === index ? { ...item, [field]: value } : item,
      ),
    )
    setLocalErrors((errors) => {
      const next = { ...errors }
      delete next[`${index}.${field}`]
      return next
    })
  }

  const validate = (): boolean => {
    const errors: Record<string, string> = {}
    const identityNumbers = new Set<string>()

    passengers.forEach((passenger, index) => {
      if (!passenger.name.trim()) {
        errors[`${index}.name`] = 'Nama penumpang wajib diisi.'
      }

      if (
        passenger.identity_type === 'ktp'
          ? !/^\d{16}$/.test(passenger.identity_number)
          : !/^[A-Za-z0-9]{6,9}$/.test(passenger.identity_number)
      ) {
        errors[`${index}.identity_number`] =
          passenger.identity_type === 'ktp'
            ? 'Nomor KTP harus 16 digit.'
            : 'Nomor passport harus 6-9 huruf atau angka.'
      }

      if (identityNumbers.has(passenger.identity_number)) {
        errors[`${index}.identity_number`] = 'Nomor identitas tidak boleh sama dalam satu booking.'
      }
      identityNumbers.add(passenger.identity_number)
    })

    setLocalErrors(errors)
    return Object.keys(errors).length === 0
  }

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()

    if (!validate()) {
      return
    }

    try {
      const booking = await bookingMutation.mutateAsync({
        schedule_id: selection.schedule_id,
        origin: selection.origin,
        destination: selection.destination,
        class: selection.class,
        client_request_id: clientRequestId,
        passengers,
      })
      navigate(`/bayar/${booking.code}`, { replace: true })
    } catch {
      // The mutation error is shown below.
    }
  }

  const apiError = bookingMutation.error instanceof ApiError
    ? bookingMutation.error
    : null

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-3xl font-extrabold">Data penumpang</h1>
        <p className="mt-2 text-[#607080]">
          {selection.origin} → {selection.destination} · {selection.train_name} · {classLabel(selection.class)}
        </p>
      </div>

      <div role="note" className="rounded-xl border border-[#C9CFD6] bg-white px-5 py-4 text-sm text-[#607080]">
        Gunakan data karangan untuk proyek simulasi ini. Jangan memasukkan data identitas asli.
      </div>

      {apiError && <ApiErrorNotice error={apiError} title="Booking tidak dapat dibuat." />}

      <form onSubmit={handleSubmit} noValidate className="grid gap-6 lg:grid-cols-[1fr_18rem]">
        <div className="space-y-5">
          {passengers.map((passenger, index) => {
            const seat = selectedSeats[index]

            return (
              <fieldset key={seat.id} className="rounded-xl border border-[#C9CFD6] bg-white p-5">
                <legend className="px-2 font-extrabold">
                  Penumpang {index + 1} · Kursi {seat.row_number}{seat.seat_letter}
                </legend>
                <div className="mt-3 grid gap-4 sm:grid-cols-2">
                  <label className="block text-sm font-bold sm:col-span-2">
                    Nama
                    <input
                      value={passenger.name}
                      onChange={(event) => updatePassenger(index, 'name', event.target.value)}
                      autoComplete="off"
                      className="mt-2 w-full rounded-lg border border-[#C9CFD6] px-3 py-3 focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
                    />
                    {localErrors[`${index}.name`] && (
                      <span className="mt-1 block text-sm text-[#C8102E]">{localErrors[`${index}.name`]}</span>
                    )}
                  </label>
                  <label className="block text-sm font-bold">
                    Jenis identitas
                    <select
                      value={passenger.identity_type}
                      onChange={(event) => updatePassenger(index, 'identity_type', event.target.value)}
                      className="mt-2 w-full rounded-lg border border-[#C9CFD6] px-3 py-3 focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
                    >
                      <option value="ktp">KTP</option>
                      <option value="passport">Passport</option>
                    </select>
                  </label>
                  <label className="block text-sm font-bold">
                    Nomor identitas
                    <input
                      value={passenger.identity_number}
                      onChange={(event) => updatePassenger(index, 'identity_number', event.target.value)}
                      autoComplete="off"
                      inputMode={passenger.identity_type === 'ktp' ? 'numeric' : 'text'}
                      className="mt-2 w-full rounded-lg border border-[#C9CFD6] px-3 py-3 focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
                    />
                    {localErrors[`${index}.identity_number`] && (
                      <span className="mt-1 block text-sm text-[#C8102E]">{localErrors[`${index}.identity_number`]}</span>
                    )}
                  </label>
                </div>
              </fieldset>
            )
          })}
        </div>

        <aside className="h-fit rounded-xl border border-[#C9CFD6] bg-white p-5 lg:sticky lg:top-6">
          <h2 className="text-lg font-extrabold">Ringkasan booking</h2>
          <p className="mt-3 text-sm text-[#607080]">
            {selectedSeats.length} penumpang · {classLabel(selection.class)}
          </p>
          <div className="mt-5 flex items-center justify-between border-t border-[#C9CFD6] pt-4">
            <span className="font-bold">Total</span>
            <span className="text-xl font-extrabold">{formatCurrency(total)}</span>
          </div>
          <button
            type="submit"
            disabled={bookingMutation.isPending}
            className="mt-5 w-full rounded-lg bg-[#C8102E] px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
          >
            {bookingMutation.isPending ? 'Membuat booking...' : 'Buat booking'}
          </button>
        </aside>
      </form>
    </div>
  )
}
