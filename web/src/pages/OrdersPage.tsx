import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { ApiErrorNotice } from '../components/ApiErrorNotice'
import { StatusMessage } from '../components/StatusMessage'
import { usePageTitle } from '../hooks/usePageTitle'
import { apiFetch, ApiError } from '../lib/api'
import { classLabel, formatCurrency, formatTime } from '../lib/format'
import type { Booking, BookingPage } from '../types/api'

export function OrdersPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const page = Number(searchParams.get('page') || '1')
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [cancelCode, setCancelCode] = useState('')
  usePageTitle('Pesanan Saya - WHOOSH')

  const ordersQuery = useQuery({
    queryKey: ['orders', page],
    queryFn: async () =>
      (await apiFetch<BookingPage>(`/bookings?page=${page}`)).data,
  })

  const cancelMutation = useMutation({
    mutationFn: async (code: string) =>
      (await apiFetch<Booking>(`/bookings/${code}/cancel`, {
        method: 'POST',
      })).data,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['orders'] })
      setCancelCode('')
    },
  })

  const cancelBooking = (code: string) => {
    if (!window.confirm('Batalkan booking ini? Kursi akan dilepas kembali.')) {
      return
    }

    setCancelCode(code)
    cancelMutation.mutate(code)
  }

  const error = ordersQuery.error instanceof ApiError
    ? ordersQuery.error
    : null
  const cancelError = cancelMutation.error instanceof ApiError
    ? cancelMutation.error
    : null

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-3xl font-extrabold">Pesanan saya</h1>
        <p className="mt-2 text-[#607080]">Lanjutkan pembayaran, lihat tiket, atau batalkan booking.</p>
      </div>

      {ordersQuery.isPending && <StatusMessage title="Memuat pesanan..." />}
      {error && <ApiErrorNotice error={error} title="Pesanan tidak dapat dimuat." />}
      {cancelError && <ApiErrorNotice error={cancelError} title="Booking tidak dapat dibatalkan." />}

      {ordersQuery.data?.items.length === 0 && (
        <StatusMessage title="Belum ada pesanan">
          Pilih jadwal dan kursi untuk membuat booking pertama.
        </StatusMessage>
      )}

      {ordersQuery.data?.items.map((booking) => (
        <article key={booking.code} className="rounded-xl border border-[#C9CFD6] bg-white p-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p className="text-sm text-[#607080]">Kode booking</p>
              <p className="mt-1 font-mono font-extrabold">{booking.code}</p>
            </div>
            <BookingStatus status={booking.status} />
          </div>
          <div className="mt-5 grid gap-4 sm:grid-cols-[1fr_auto_1fr] sm:items-center">
            <div>
              <p className="text-xl font-extrabold">{formatTime(booking.origin.departure_at)}</p>
              <p className="text-sm text-[#607080]">{booking.origin.name}</p>
            </div>
            <span aria-hidden="true" className="hidden text-[#C9CFD6] sm:block">→</span>
            <div className="sm:text-right">
              <p className="text-xl font-extrabold">{formatTime(booking.destination.arrival_at)}</p>
              <p className="text-sm text-[#607080]">{booking.destination.name}</p>
            </div>
          </div>
          <div className="mt-5 flex flex-wrap items-center gap-3 border-t border-[#C9CFD6] pt-4 text-sm">
            <span className="font-bold">{classLabel(booking.class)}</span>
            <span className="text-[#607080]">{booking.passengers.length} penumpang</span>
            <span className="ml-auto font-extrabold">{formatCurrency(booking.total_price)}</span>
          </div>
          <div className="mt-4 flex flex-wrap gap-3">
            <Link
              to={`/pesanan/${booking.code}`}
              className="rounded-lg border border-[#C9CFD6] px-4 py-2 font-bold hover:border-[#C8102E] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
            >
              Detail
            </Link>
            {booking.status === 'pending_payment' && (
              <>
                <button
                  type="button"
                  onClick={() => navigate(`/bayar/${booking.code}`)}
                  className="rounded-lg bg-[#C8102E] px-4 py-2 font-bold text-white hover:bg-[#A20D26] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
                >
                  Lanjut bayar
                </button>
                <button
                  type="button"
                  onClick={() => cancelBooking(booking.code)}
                  disabled={cancelMutation.isPending && cancelCode === booking.code}
                  className="rounded-lg border border-[#C8102E] px-4 py-2 font-bold text-[#C8102E] disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
                >
                  Batalkan
                </button>
              </>
            )}
            {booking.status === 'paid' && (
              <button
                type="button"
                onClick={() => navigate(`/tiket/${booking.code}`)}
                className="rounded-lg bg-[#C8102E] px-4 py-2 font-bold text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
              >
                Lihat tiket
              </button>
            )}
          </div>
        </article>
      ))}

      {ordersQuery.data && ordersQuery.data.pagination.last_page > 1 && (
        <nav aria-label="Paginasi pesanan" className="flex items-center justify-center gap-3">
          <button
            type="button"
            disabled={page <= 1}
            onClick={() => setSearchParams({ page: String(page - 1) })}
            className="rounded-lg border border-[#C9CFD6] px-4 py-2 font-bold disabled:opacity-50"
          >
            Sebelumnya
          </button>
          <span className="text-sm text-[#607080]">
            Halaman {page} dari {ordersQuery.data.pagination.last_page}
          </span>
          <button
            type="button"
            disabled={page >= ordersQuery.data.pagination.last_page}
            onClick={() => setSearchParams({ page: String(page + 1) })}
            className="rounded-lg border border-[#C9CFD6] px-4 py-2 font-bold disabled:opacity-50"
          >
            Berikutnya
          </button>
        </nav>
      )}
    </div>
  )
}

function BookingStatus({ status }: { status: Booking['status'] }) {
  const labels: Record<Booking['status'], string> = {
    pending_payment: 'Menunggu pembayaran',
    paid: 'Sudah dibayar',
    cancelled: 'Dibatalkan',
    expired: 'Kedaluwarsa',
  }

  return (
    <span className="rounded-full border border-[#C9CFD6] bg-[#F3F5F7] px-3 py-1 text-xs font-bold">
      {labels[status]}
    </span>
  )
}
