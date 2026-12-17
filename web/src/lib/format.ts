export function formatCurrency(value: number): string {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(value)
}

export function formatTime(value: string): string {
  return new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'Asia/Jakarta',
  }).format(new Date(value))
}

export function formatDuration(minutes: number): string {
  const hours = Math.floor(minutes / 60)
  const remainder = minutes % 60

  if (hours === 0) {
    return `${remainder} menit`
  }

  return remainder === 0 ? `${hours} jam` : `${hours} jam ${remainder} menit`
}

export function formatIndonesianDate(value: string): string {
  if (!value) {
    return 'Pilih tanggal'
  }

  return new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
  }).format(new Date(`${value}T00:00:00Z`))
}

export function formatTrainNumber(trainCode: string): string {
  const suffix = trainCode.replace(/^WHOOSH-/, '')

  return `K-${suffix}`
}

export function classLabel(value: string): string {
  const labels: Record<string, string> = {
    first: 'First',
    business: 'Business',
    premium_economy: 'Premium Economy',
  }

  return labels[value] || value
}
