import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import { ApiErrorNotice } from '../components/ApiErrorNotice'
import { StatusMessage } from '../components/StatusMessage'
import { usePageTitle } from '../hooks/usePageTitle'
import { apiFetch, ApiError } from '../lib/api'
import { classLabel, formatCurrency, formatTime } from '../lib/format'
import type { Booking } from '../types/api'

export function OrderDetailPage() {
  const { code = '' } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [cancelRequested, setCancelRequested] = useState(false)
  usePageTitle(`Detail Pesanan - ${code} - WHOOSH`)

  const bookingQuery = useQuery({
    queryKey: ['booking', code],
    queryFn: async () => (await apiFetch<Booking>(`/bookings/${code}`)).data,
    enabled: Boolean(code),
  })

  const cancelMutation = useMutation({
    mutationFn: async () =>
      (await apiFetch<Booking>(`/bookings/${code}/cancel`, {
        method: 'POST',
      })).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['booking', code] })
      queryClient.invalidateQueries({ queryKey: ['orders'] })
      setCancelRequested(false)
    },
  })

  if (!code) {
    return <Navigate to="/pesanan" replace />
  }

  const booking = bookingQuery.data
  const error = bookingQuery.error instanceof ApiError
    ? bookingQuery.error
    : null
  const cancelError = cancelMutation.error instanceof ApiError
    ? cancelMutation.error
    : null

  const requestCancel = () => {
    if (!window.confirm('Batalkan booking ini? Kursi akan dilepas kembali.')) {
      return
    }

    setCancelRequested(true)
    cancelMutation.mutate()
  }

  return (
    <div className="space-y-6">
      <h1 className="text-3xl font-extrabold">Detail pesanan</h1>
      {bookingQuery.isPending && <StatusMessage title="Memuat pesanan..." />}
      {error && <ApiErrorNotice error={error} title="Pesanan tidak dapat dimuat." />}
      {cancelError && <ApiErrorNotice error={cancelError} title="Booking tidak dapat dibatalkan." />}

      {booking && (
        <article className="rounded-xl border border-[#C9CFD6] bg-white p-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p className="text-sm text-[#607080]">Kode booking</p>
              <p className="mt-1 font-mono text-xl font-extrabold">{booking.code}</p>
            </div>
            <span className="rounded-full border border-[#C9CFD6] px-3 py-1 text-xs font-bold">
              {booking.status}
            </span>
          </div>

          <div className="mt-6 grid gap-5 sm:grid-cols-2">
            <div>
              <p className="text-sm text-[#607080]">Berangkat</p>
              <p className="mt-1 text-xl font-extrabold">{formatTime(booking.origin.departure_at)}</p>
              <p>{booking.origin.name}</p>
            </div>
            <div>
              <p className="text-sm text-[#607080]">Tiba</p>
              <p className="mt-1 text-xl font-extrabold">{formatTime(booking.destination.arrival_at)}</p>
              <p>{booking.destination.name}</p>
            </div>
          </div>

          <dl className="mt-6 grid gap-3 border-t border-[#C9CFD6] pt-5 sm:grid-cols-2">
            <div>
              <dt className="text-sm text-[#607080]">Kelas</dt>
              <dd className="font-bold">{classLabel(booking.class)}</dd>
            </div>
            <div>
              <dt className="text-sm text-[#607080]">Total</dt>
              <dd className="font-bold">{formatCurrency(booking.total_price)}</dd>
            </div>
          </dl>

          <div className="mt-6 border-t border-[#C9CFD6] pt-5">
            <h2 className="font-extrabold">Penumpang</h2>
            <ul className="mt-3 space-y-3">
              {booking.passengers.map((passenger, index) => (
                <li key={`${passenger.seat.row_number}-${passenger.seat.seat_letter}`} className="flex flex-wrap justify-between gap-2 text-sm">
                  <span>
                    {index + 1}. {passenger.name}
                  </span>
                  <span className="text-[#607080]">
                    {passenger.identity_type.toUpperCase()} · {passenger.identity_number} · Kursi {passenger.seat.row_number}{passenger.seat.seat_letter}
                  </span>
                </li>
              ))}
            </ul>
          </div>

          <div className="mt-6 flex flex-wrap gap-3 border-t border-[#C9CFD6] pt-5">
            {booking.status === 'pending_payment' && (
              <>
                <button
                  type="button"
                  onClick={() => navigate(`/bayar/${booking.code}`)}
                  className="rounded-lg bg-[#C8102E] px-4 py-3 font-bold text-white"
                >
                  Lanjut bayar
                </button>
                <button
                  type="button"
                  onClick={requestCancel}
                  disabled={cancelRequested && cancelMutation.isPending}
                  className="rounded-lg border border-[#C8102E] px-4 py-3 font-bold text-[#C8102E] disabled:opacity-50"
                >
                  Batalkan
                </button>
              </>
            )}
            {booking.status === 'paid' && (
              <button
                type="button"
                onClick={() => navigate(`/tiket/${booking.code}`)}
                className="rounded-lg bg-[#C8102E] px-4 py-3 font-bold text-white"
              >
                Lihat tiket
              </button>
            )}
          </div>
        </article>
      )}
    </div>
  )
}
