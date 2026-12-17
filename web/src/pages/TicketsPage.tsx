import { useQuery } from '@tanstack/react-query'
import { QRCodeSVG } from 'qrcode.react'
import { Navigate, useParams } from 'react-router-dom'
import { ApiErrorNotice } from '../components/ApiErrorNotice'
import { StatusMessage } from '../components/StatusMessage'
import { usePageTitle } from '../hooks/usePageTitle'
import { apiFetch, ApiError } from '../lib/api'
import { classLabel, formatTime } from '../lib/format'
import type { Ticket } from '../types/api'

export function TicketsPage() {
  const { code = '' } = useParams()
  usePageTitle(`E-Tiket - ${code} - WHOOSH`)

  const ticketsQuery = useQuery({
    queryKey: ['tickets', code],
    queryFn: async () => (await apiFetch<Ticket[]>(`/bookings/${code}/tickets`)).data,
    enabled: Boolean(code),
  })

  if (!code) {
    return <Navigate to="/pesanan" replace />
  }

  const error = ticketsQuery.error instanceof ApiError
    ? ticketsQuery.error
    : null

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-3xl font-extrabold">E-tiket</h1>
        <p className="mt-2 text-[#607080]">Booking {code}</p>
      </div>

      {ticketsQuery.isPending && <StatusMessage title="Memuat e-tiket..." />}
      {error && <ApiErrorNotice error={error} title="E-tiket tidak dapat dimuat." />}

      {ticketsQuery.data && (
        <div className="grid gap-5 lg:grid-cols-2">
          {ticketsQuery.data.map((ticket) => (
            <article key={ticket.code} className="rounded-xl border border-[#C9CFD6] bg-white p-5">
              <div className="flex flex-col items-center gap-5 sm:flex-row sm:items-start">
                <div className="rounded-lg bg-white p-2 ring-1 ring-[#C9CFD6]">
                  <QRCodeSVG value={ticket.qr_payload} size={150} level="M" />
                </div>
                <div className="min-w-0 flex-1">
                  <p className="text-sm text-[#607080]">Kode tiket</p>
                  <p className="break-all font-mono font-extrabold">{ticket.code}</p>
                  <p className="mt-3 text-lg font-extrabold">{ticket.passenger_name}</p>
                  <p className="text-sm text-[#607080]">
                    Kursi {ticket.seat.row_number}{ticket.seat.seat_letter} · Gerbong {ticket.seat.coach_number}
                  </p>
                </div>
              </div>

              <dl className="mt-5 grid gap-3 border-t border-[#C9CFD6] pt-5 sm:grid-cols-2">
                <div>
                  <dt className="text-xs text-[#607080]">Kode booking</dt>
                  <dd className="font-bold">{ticket.booking_code}</dd>
                </div>
                <div>
                  <dt className="text-xs text-[#607080]">Kelas</dt>
                  <dd className="font-bold">{classLabel(ticket.class)}</dd>
                </div>
                <div>
                  <dt className="text-xs text-[#607080]">Rangkaian</dt>
                  <dd className="font-bold">{ticket.train_name} · {ticket.trip_code}</dd>
                </div>
                <div>
                  <dt className="text-xs text-[#607080]">Perjalanan</dt>
                  <dd className="font-bold">
                    {ticket.origin.name} → {ticket.destination.name}
                  </dd>
                </div>
                <div>
                  <dt className="text-xs text-[#607080]">Berangkat</dt>
                  <dd className="font-bold">{formatTime(ticket.origin.departure_at)}</dd>
                </div>
                <div>
                  <dt className="text-xs text-[#607080]">Tiba</dt>
                  <dd className="font-bold">{formatTime(ticket.destination.arrival_at)}</dd>
                </div>
              </dl>
            </article>
          ))}
        </div>
      )}
    </div>
  )
}
