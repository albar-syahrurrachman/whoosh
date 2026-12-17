import { ApiError, validationMessages } from '../lib/api'
import { StatusMessage } from './StatusMessage'

interface ApiErrorNoticeProps {
  error: ApiError
  title?: string
}

export function ApiErrorNotice({ error, title }: ApiErrorNoticeProps) {
  const messages = validationMessages(error.errors)
  const conflictActions: Record<string, string> = {
    seat_taken: 'Muat ulang denah kursi lalu pilih kursi yang masih tersedia.',
    booking_closed: 'Pilih jadwal lain atau kembali ke pencarian.',
    schedule_unavailable: 'Pilih jadwal lain yang masih aktif.',
    pending_limit: 'Bayar atau batalkan salah satu booking pending sebelum membuat booking baru.',
    booking_not_cancellable: 'Booking ini tidak dapat dibatalkan. Cek pesanan untuk langkah berikutnya.',
    payment_expired: 'Waktu pembayaran habis. Buat booking baru.',
    payment_not_allowed: 'Cek status pesanan untuk melanjutkan langkah yang tersedia.',
    booking_not_paid: 'Lanjutkan pembayaran untuk mendapatkan e-tiket.',
  }

  return (
    <StatusMessage
      title={
        title ||
        (error.status === 429
          ? 'Terlalu banyak permintaan.'
          : error.code
            ? 'Permintaan tidak dapat dilanjutkan.'
            : 'Permintaan gagal.')
      }
      tone="error"
    >
      <p>{error.message}</p>
      {error.code && conflictActions[error.code] && (
        <p className="mt-2 font-bold">{conflictActions[error.code]}</p>
      )}
      {messages.map((message, index) => (
        <p key={`${message}-${index}`}>{message}</p>
      ))}
    </StatusMessage>
  )
}
