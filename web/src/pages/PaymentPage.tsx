import { useMutation, useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import { ApiErrorNotice } from '../components/ApiErrorNotice'
import { StatusMessage } from '../components/StatusMessage'
import { useCountdown } from '../hooks/useCountdown'
import { usePageTitle } from '../hooks/usePageTitle'
import { apiFetch, ApiError } from '../lib/api'
import { formatCurrency, formatTime } from '../lib/format'
import type { Booking, Payment } from '../types/api'

const methods: Array<{
  value: Payment['method']
  label: string
}> = [
  { value: 'virtual_account', label: 'Virtual Account' },
  { value: 'qris', label: 'QRIS' },
  { value: 'ewallet', label: 'E-Wallet' },
]

export function PaymentPage() {
  const { code = '' } = useParams()
  const navigate = useNavigate()
  const [method, setMethod] = useState<Payment['method']>('virtual_account')

  usePageTitle(`Pembayaran - ${code} - WHOOSH`)

  const bookingQuery = useQuery({
    queryKey: ['booking', code],
    queryFn: async () => (await apiFetch<Booking>(`/bookings/${code}`)).data,
    enabled: Boolean(code),
  })
  const booking = bookingQuery.data
  const seconds = useCountdown(
    booking?.status === 'pending_payment' ? booking.expires_at : undefined,
  )

  const payMutation = useMutation({
    mutationFn: async (selectedMethod: Payment['method']) =>
      (await apiFetch<Payment>(`/bookings/${code}/pay`, {
        method: 'POST',
        body: JSON.stringify({ method: selectedMethod }),
      })).data,
  })

  const simulateMutation = useMutation({
    mutationFn: async () =>
      (await apiFetch<Payment>(`/bookings/${code}/payment/simulate`, {
        method: 'POST',
      })).data,
  })

  useEffect(() => {
    if (
      booking?.status === 'pending_payment'
      && payMutation.data === undefined
      && !payMutation.isPending
    ) {
      payMutation.mutate(method)
    }
  }, [booking?.status, method, payMutation])

  useEffect(() => {
    if (booking?.status === 'paid') {
      navigate(`/tiket/${code}`, { replace: true })
    }
  }, [booking?.status, code, navigate])

  if (!code) {
    return <Navigate to="/pesanan" replace />
  }

  const payError = payMutation.error instanceof ApiError
    ? payMutation.error
    : null
  const simulateError = simulateMutation.error instanceof ApiError
    ? simulateMutation.error
    : null

  const changeMethod = (selectedMethod: Payment['method']) => {
    setMethod(selectedMethod)
    payMutation.mutate(selectedMethod)
  }

  const formatCountdown = (): string => {
    const minutes = Math.floor(seconds / 60)
    const remainingSeconds = seconds % 60

    return `${String(minutes).padStart(2, '0')}:${String(remainingSeconds).padStart(2, '0')}`
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-3xl font-extrabold">Pembayaran simulasi</h1>
        <p className="mt-2 text-[#607080]">
          Booking {code} · Tidak ada pembayaran nyata atau layanan luar.
        </p>
      </div>

      {bookingQuery.isPending && <StatusMessage title="Memuat booking..." />}
      {bookingQuery.error instanceof ApiError && (
        <ApiErrorNotice error={bookingQuery.error} title="Booking tidak dapat dimuat." />
      )}

      {booking && booking.status !== 'pending_payment' && (
        <StatusMessage
          title={
            booking.status === 'paid'
              ? 'Booking sudah dibayar.'
              : booking.status === 'expired'
                ? 'Waktu pembayaran telah habis.'
                : 'Booking telah dibatalkan.'
          }
          tone="error"
        >
          {booking.status === 'paid'
            ? 'E-tiket dapat dilihat dari halaman pesanan.'
            : 'Buat booking baru untuk melanjutkan perjalanan.'}
        </StatusMessage>
      )}

      {booking?.status === 'pending_payment' && (
        <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
          <section className="space-y-5">
            <div className="rounded-xl border border-[#C9CFD6] bg-white p-5">
              <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                  <p className="text-sm text-[#607080]">Kode booking</p>
                  <p className="mt-1 text-xl font-extrabold">{booking.code}</p>
                </div>
                <div className="text-right">
                  <p className="text-sm text-[#607080]">Waktu tersisa</p>
                  <p className={`mt-1 text-2xl font-extrabold ${seconds <= 60 ? 'text-[#C8102E]' : ''}`}>
                    {formatCountdown()}
                  </p>
                </div>
              </div>
              <div className="mt-5 grid gap-3 sm:grid-cols-2">
                <div>
                  <p className="text-sm text-[#607080]">Keberangkatan</p>
                  <p className="font-bold">{formatTime(booking.origin.departure_at)} · {booking.origin.name}</p>
                </div>
                <div>
                  <p className="text-sm text-[#607080]">Kedatangan</p>
                  <p className="font-bold">{formatTime(booking.destination.arrival_at)} · {booking.destination.name}</p>
                </div>
              </div>
            </div>

            <fieldset className="rounded-xl border border-[#C9CFD6] bg-white p-5">
              <legend className="px-2 font-extrabold">Metode pembayaran simulasi</legend>
              <div className="mt-3 grid gap-3 sm:grid-cols-3">
                {methods.map((item) => (
                  <label key={item.value} className="cursor-pointer">
                    <input
                      type="radio"
                      name="method"
                      value={item.value}
                      checked={method === item.value}
                      onChange={() => changeMethod(item.value)}
                      className="sr-only"
                    />
                    <span className={`block rounded-lg border px-3 py-3 text-center text-sm font-bold ${
                      method === item.value
                        ? 'border-[#C8102E] bg-[#FFF4F5] text-[#C8102E]'
                        : 'border-[#C9CFD6] text-[#1B2430]'
                    }`}>
                      {item.label}
                    </span>
                  </label>
                ))}
              </div>
            </fieldset>

            {payError && <ApiErrorNotice error={payError} title="Instruksi pembayaran gagal." />}
            {simulateError && <ApiErrorNotice error={simulateError} title="Simulasi pembayaran gagal." />}
          </section>

          <aside className="h-fit rounded-xl border border-[#C9CFD6] bg-white p-5 lg:sticky lg:top-6">
            <p className="text-sm font-bold text-[#C8102E]">SIMULASI</p>
            <h2 className="mt-2 text-lg font-extrabold">Kode bayar</h2>
            {payMutation.isPending && <StatusMessage title="Menyiapkan instruksi..." />}
            {payMutation.data && (
              <div className="mt-4">
                <p className="break-all rounded-lg bg-[#F3F5F7] px-3 py-4 text-center font-mono font-bold">
                  {payMutation.data.payment_code}
                </p>
                <p className="mt-3 text-sm text-[#607080]">
                  {methods.find((item) => item.value === payMutation.data?.method)?.label}
                </p>
              </div>
            )}
            <div className="mt-5 flex items-center justify-between border-t border-[#C9CFD6] pt-4">
              <span className="font-bold">Jumlah</span>
              <span className="text-xl font-extrabold">{formatCurrency(booking.total_price)}</span>
            </div>
            <button
              type="button"
              onClick={() => simulateMutation.mutate()}
              disabled={!payMutation.data || payMutation.isPending || simulateMutation.isPending || seconds === 0}
              className="mt-5 w-full rounded-lg bg-[#C8102E] px-4 py-3 font-bold text-white disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
            >
              {simulateMutation.isPending ? 'Memproses simulasi...' : 'Simulasikan pembayaran'}
            </button>
            <p className="mt-3 text-xs leading-5 text-[#607080]">
              Tombol ini hanya menandai pembayaran simulasi dan tidak mengirim uang.
            </p>
          </aside>
        </div>
      )}
    </div>
  )
}
