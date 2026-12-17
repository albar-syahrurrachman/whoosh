import { useQuery } from '@tanstack/react-query'
import { useMemo, useState } from 'react'
import { Navigate, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { ApiErrorNotice } from '../components/ApiErrorNotice'
import { StatusMessage } from '../components/StatusMessage'
import { usePageTitle } from '../hooks/usePageTitle'
import { apiFetch, ApiError } from '../lib/api'
import { classLabel, formatCurrency } from '../lib/format'
import type {
  BookingSelection,
  Seat,
  SeatMap,
} from '../types/api'

interface SeatRouteState {
  selection?: BookingSelection
}

export function SeatsPage() {
  const location = useLocation()
  const navigate = useNavigate()
  const { user } = useAuth()
  const state = location.state as SeatRouteState | null
  const selection = state?.selection
  const [selectedSeats, setSelectedSeats] = useState<Seat[]>([])
  const [selectionError, setSelectionError] = useState('')

  usePageTitle(selection ? `Pilih Kursi - ${selection.train_name} - WHOOSH` : 'Pilih Kursi - WHOOSH')

  const seatQuery = useQuery({
    queryKey: [
      'seat-map',
      selection?.schedule_id,
      selection?.origin,
      selection?.destination,
    ],
    queryFn: async () => {
      if (!selection) {
        throw new Error('Pilihan perjalanan tidak tersedia.')
      }

      const query = new URLSearchParams({
        origin: selection.origin,
        destination: selection.destination,
      })

      return (await apiFetch<SeatMap>(
        `/schedules/${selection.schedule_id}/seats?${query.toString()}`,
      )).data
    },
    enabled: Boolean(selection),
  })

  const coaches = useMemo(
    () =>
      seatQuery.data?.coaches.filter(
        (coach) => coach.class === selection?.class,
      ) || [],
    [seatQuery.data, selection?.class],
  )

  if (!selection) {
    return <Navigate to="/" replace />
  }

  const toggleSeat = (seat: Seat) => {
    setSelectionError('')

    if (seat.status !== 'available') {
      return
    }

    const alreadySelected = selectedSeats.some((item) => item.id === seat.id)

    if (alreadySelected) {
      setSelectedSeats((items) => items.filter((item) => item.id !== seat.id))
      return
    }

    if (selectedSeats.length >= 4) {
      setSelectionError('Maksimal empat kursi per booking.')
      return
    }

    setSelectedSeats((items) => [...items, seat])
  }

  const continueToPassengers = () => {
    if (selectedSeats.length === 0) {
      setSelectionError('Pilih minimal satu kursi.')
      return
    }

    const routeState = {
      selection,
      selectedSeats,
    }

    if (!user) {
      navigate('/masuk', {
        state: {
          from: '/penumpang',
          selection: routeState,
        },
      })
      return
    }

    navigate('/penumpang', { state: routeState })
  }

  const error = seatQuery.error instanceof ApiError
    ? seatQuery.error
    : null

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-3xl font-extrabold">Pilih kursi</h1>
        <p className="mt-2 text-[#607080]">
          {selection.origin} → {selection.destination} · {selection.train_name} · {classLabel(selection.class)}
        </p>
      </div>

      {seatQuery.isPending && <StatusMessage title="Memuat denah kursi..." />}
      {error && <ApiErrorNotice error={error} title="Denah kursi tidak dapat dimuat." />}

      {seatQuery.data && (
        <div className="grid gap-6 lg:grid-cols-[1fr_18rem]">
          <section aria-label="Denah kursi" className="space-y-5">
            {coaches.map((coach) => (
              <div key={coach.coach_number} className="rounded-xl border border-[#C9CFD6] bg-white p-4">
                <div className="flex items-center justify-between">
                  <h2 className="font-extrabold">Gerbong {coach.coach_number}</h2>
                  <span className="text-sm text-[#607080]">{classLabel(coach.class)}</span>
                </div>
                <div className="mt-5 space-y-3">
                  {Array.from(
                    new Set(coach.seats.map((seat) => seat.row_number)),
                  ).map((rowNumber) => {
                    const rowSeats = coach.seats
                      .filter((seat) => seat.row_number === rowNumber)
                      .sort((a, b) => a.seat_letter.localeCompare(b.seat_letter))

                    return (
                      <div key={rowNumber} className="grid grid-cols-[2rem_1fr_1fr_2rem_1fr_1fr] items-center gap-2">
                        <span className="text-center text-xs font-bold text-[#607080]">{rowNumber}</span>
                        {rowSeats.slice(0, 2).map((seat) => (
                          <SeatButton
                            key={seat.id}
                            seat={seat}
                            selected={selectedSeats.some((item) => item.id === seat.id)}
                            onToggle={toggleSeat}
                          />
                        ))}
                        <span aria-hidden="true" className="text-center text-[#C9CFD6]">│</span>
                        {rowSeats.slice(2).map((seat) => (
                          <SeatButton
                            key={seat.id}
                            seat={seat}
                            selected={selectedSeats.some((item) => item.id === seat.id)}
                            onToggle={toggleSeat}
                          />
                        ))}
                      </div>
                    )
                  })}
                </div>
                <div className="mt-5 flex flex-wrap gap-4 text-xs text-[#607080]">
                  <span><b className="text-[#1B2430]">□ Tersedia</b></span>
                  <span><b className="text-[#1B2430]">× Terisi</b></span>
                  <span><b className="text-[#C8102E]">✓ Dipilih</b></span>
                </div>
              </div>
            ))}
          </section>

          <aside className="h-fit rounded-xl border border-[#C9CFD6] bg-white p-5 lg:sticky lg:top-6">
            <h2 className="text-lg font-extrabold">Ringkasan kursi</h2>
            <p className="mt-2 text-sm text-[#607080]">
              {selectedSeats.length === 0
                ? 'Belum ada kursi dipilih.'
                : `${selectedSeats.length} kursi dipilih.`}
            </p>
            <ul className="mt-4 space-y-2 text-sm">
              {selectedSeats.map((seat) => (
                <li key={seat.id} className="flex justify-between">
                  <span>Kursi {seat.row_number}{seat.seat_letter}</span>
                  <span className="font-bold">{formatCurrency(selection.fare)}</span>
                </li>
              ))}
            </ul>
            <div className="mt-5 flex items-center justify-between border-t border-[#C9CFD6] pt-4">
              <span className="font-bold">Total</span>
              <span className="text-xl font-extrabold">
                {formatCurrency(selection.fare * selectedSeats.length)}
              </span>
            </div>
            {selectionError && <p role="alert" className="mt-3 text-sm font-bold text-[#C8102E]">{selectionError}</p>}
            <button
              type="button"
              onClick={continueToPassengers}
              disabled={selectedSeats.length === 0}
              className="mt-5 w-full rounded-lg bg-[#C8102E] px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
            >
              Lanjut ke penumpang
            </button>
          </aside>
        </div>
      )}
    </div>
  )
}

function SeatButton({
  seat,
  selected,
  onToggle,
}: {
  seat: Seat
  selected: boolean
  onToggle: (seat: Seat) => void
}) {
  const unavailable = seat.status !== 'available'
  const statusText = selected
    ? 'dipilih'
    : seat.status === 'available'
      ? 'tersedia'
      : seat.status === 'held'
        ? 'ditahan'
        : 'terisi'

  return (
    <button
      type="button"
      disabled={unavailable}
      onClick={() => onToggle(seat)}
      aria-pressed={selected}
      aria-label={`Kursi ${seat.row_number}${seat.seat_letter}, ${statusText}`}
      className={`min-h-11 rounded-lg border px-2 py-2 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E] ${
        selected
          ? 'border-[#C8102E] bg-[#C8102E] text-white'
          : unavailable
            ? 'cursor-not-allowed border-[#C9CFD6] bg-[#E8EBEE] text-[#607080]'
            : 'border-[#C9CFD6] bg-white text-[#1B2430] hover:border-[#C8102E]'
      }`}
    >
      {selected ? '✓' : unavailable ? '×' : '□'} {seat.row_number}{seat.seat_letter}
    </button>
  )
}
