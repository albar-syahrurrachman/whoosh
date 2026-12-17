import { useQuery } from '@tanstack/react-query'
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { RouteLine } from '../components/RouteLine'
import { StatusMessage } from '../components/StatusMessage'
import { usePageTitle } from '../hooks/usePageTitle'
import { useSlowRequest } from '../hooks/useSlowRequest'
import { apiFetch, ApiError, validationMessages } from '../lib/api'
import {
  classLabel,
  formatCurrency,
  formatDuration,
  formatIndonesianDate,
  formatTime,
  formatTrainNumber,
} from '../lib/format'
import type { ScheduleResult, Station } from '../types/api'

function todayString(): string {
  const date = new Date()
  const offset = date.getTimezoneOffset()

  return new Date(date.getTime() - offset * 60_000).toISOString().slice(0, 10)
}

function maxDateString(): string {
  const date = new Date()
  date.setDate(date.getDate() + 30)

  return date.toISOString().slice(0, 10)
}

export function HomePage() {
  const { user } = useAuth()
  const navigate = useNavigate()
  const [urlSearchParams, setUrlSearchParams] = useSearchParams()
  const urlOrigin = urlSearchParams.get('origin') || ''
  const urlDestination = urlSearchParams.get('destination') || ''
  const urlDate = urlSearchParams.get('date') || todayString()
  const [origin, setOrigin] = useState(urlOrigin)
  const [destination, setDestination] = useState(urlDestination)
  const [date, setDate] = useState(urlDate)
  const [formError, setFormError] = useState('')
  const resultRef = useRef<HTMLElement>(null)

  usePageTitle('Cari Jadwal - WHOOSH')

  const activeSearch = useMemo(() => {
    const originCode = urlSearchParams.get('origin')
    const destinationCode = urlSearchParams.get('destination')
    const searchDate = urlSearchParams.get('date')

    if (!originCode || !destinationCode || !searchDate) {
      return null
    }

    return {
      origin: originCode,
      destination: destinationCode,
      date: searchDate,
    }
  }, [urlSearchParams])

  const stationsQuery = useQuery({
    queryKey: ['stations'],
    queryFn: async () => (await apiFetch<Station[]>('/stations')).data,
    staleTime: 10 * 60_000,
  })
  const stations = stationsQuery.data
  const sortedStations = useMemo(
    () => [...(stations || [])].sort((a, b) => a.line_order - b.line_order),
    [stations],
  )

  const schedulesQuery = useQuery({
    queryKey: ['schedules', activeSearch],
    queryFn: async () => {
      if (!activeSearch) {
        return []
      }

      const query = new URLSearchParams(activeSearch)

      return (await apiFetch<ScheduleResult[]>(`/schedules/search?${query.toString()}`)).data
    },
    enabled: Boolean(activeSearch),
  })
  const isSlow = useSlowRequest(
    stationsQuery.isPending || schedulesQuery.isFetching,
  )

  useEffect(() => {
    if (!activeSearch || !schedulesQuery.isSuccess) {
      return
    }

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    resultRef.current?.scrollIntoView({
      behavior: prefersReducedMotion ? 'auto' : 'smooth',
      block: 'start',
    })
  }, [activeSearch, schedulesQuery.isSuccess])

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault()
    setFormError('')

    if (!origin || !destination) {
      setFormError('Pilih stasiun asal dan tujuan.')
      return
    }

    if (origin === destination) {
      setFormError('Stasiun asal dan tujuan harus berbeda.')
      return
    }

    setUrlSearchParams({ origin, destination, date })
  }

  const swapDirection = () => {
    setOrigin(destination)
    setDestination(origin)
  }

  const chooseFare = (
    schedule: ScheduleResult,
    fareClass: ScheduleResult['fares'][number]['class'],
    fare: number,
  ) => {
    const selection = {
      schedule_id: schedule.schedule_id,
      origin: activeSearch?.origin || schedule.origin.code,
      destination: activeSearch?.destination || schedule.destination.code,
      class: fareClass,
      fare,
      trip_code: schedule.trip_code,
      train_name: schedule.train.name,
      departure_at: schedule.departure_at,
      arrival_at: schedule.arrival_at,
    }
    const destinationPath = `/kursi/${schedule.schedule_id}`

    if (!user) {
      navigate('/masuk', {
        state: {
          from: destinationPath,
          selection,
        },
      })
      return
    }

    navigate(destinationPath, { state: { selection } })
  }

  const error = schedulesQuery.error instanceof ApiError
    ? schedulesQuery.error
    : null
  const validationErrors = error?.errors || {}
  const originStation = sortedStations.find((station) => station.code === activeSearch?.origin)
  const destinationStation = sortedStations.find((station) => station.code === activeSearch?.destination)

  return (
    <div className="space-y-8">
      <section className="grid gap-8 lg:grid-cols-[1fr_1.15fr]">
        <div>
          <h1 className="text-3xl font-extrabold tracking-tight sm:text-4xl">
            Cari jadwal perjalanan
          </h1>
          <p className="mt-3 max-w-xl leading-7 text-[#607080]">
            Pilih dua stasiun dan tanggal untuk melihat perjalanan yang tersedia.
          </p>
          <form onSubmit={handleSubmit} className="mt-7 space-y-5" noValidate>
            <div className="grid gap-4 sm:grid-cols-[1fr_auto_1fr] sm:items-end">
              <label className="block text-sm font-bold">
                Stasiun asal
                <select
                  value={origin}
                  onChange={(event) => setOrigin(event.target.value)}
                  className="mt-2 w-full rounded-lg border border-[#C9CFD6] bg-white px-3 py-3 text-base text-[#1B2430] focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
                >
                  <option value="">Pilih asal</option>
                  {sortedStations.map((station) => (
                    <option key={station.code} value={station.code} disabled={station.code === destination}>
                      {station.name} ({station.code})
                    </option>
                  ))}
                </select>
              </label>
              <button
                type="button"
                onClick={swapDirection}
                aria-label="Tukar arah perjalanan"
                className="mx-auto rounded-full border border-[#C9CFD6] bg-white px-4 py-3 font-bold text-[#C8102E] hover:border-[#C8102E] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
              >
                ↔
              </button>
              <label className="block text-sm font-bold">
                Stasiun tujuan
                <select
                  value={destination}
                  onChange={(event) => setDestination(event.target.value)}
                  className="mt-2 w-full rounded-lg border border-[#C9CFD6] bg-white px-3 py-3 text-base text-[#1B2430] focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
                >
                  <option value="">Pilih tujuan</option>
                  {sortedStations.map((station) => (
                    <option key={station.code} value={station.code} disabled={station.code === origin}>
                      {station.name} ({station.code})
                    </option>
                  ))}
                </select>
              </label>
            </div>
            <label className="block text-sm font-bold">
              Tanggal perjalanan
              <input
                type="date"
                value={date}
                min={todayString()}
                max={maxDateString()}
                onChange={(event) => setDate(event.target.value)}
                className="mt-2 w-full rounded-lg border border-[#C9CFD6] bg-white px-3 py-3 text-base focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
              />
              <span className="mt-2 block text-sm font-medium text-[#607080]">
                {formatIndonesianDate(date)}
              </span>
            </label>
            {formError && <p role="alert" className="text-sm font-bold text-[#C8102E]">{formError}</p>}
            <button
              type="submit"
              disabled={stationsQuery.isPending}
              className="w-full rounded-lg bg-[#C8102E] px-5 py-3 font-bold text-white hover:bg-[#A20D26] disabled:cursor-not-allowed disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E] focus-visible:ring-offset-2"
            >
              Cari jadwal
            </button>
          </form>
        </div>
        <div className="self-center">
          <RouteLine stations={sortedStations} origin={origin} destination={destination} />
        </div>
      </section>

      {stationsQuery.isError && (
        <StatusMessage title="Daftar stasiun tidak dapat dimuat." tone="error">
          {stationsQuery.error instanceof ApiError ? stationsQuery.error.message : 'Silakan coba kembali.'}
        </StatusMessage>
      )}

      {isSlow && (
        <StatusMessage title="Server masih sedang bangun">
          Proses ini memakan waktu lebih dari 5 detik. Mohon tunggu sebentar.
        </StatusMessage>
      )}

      {schedulesQuery.isPending && activeSearch && (
        <StatusMessage title="Mencari jadwal..." />
      )}

      {error && (
        <StatusMessage title={error.status === 429 ? 'Terlalu banyak permintaan.' : 'Jadwal tidak dapat dicari.'} tone="error">
          <p>{error.message}</p>
          {validationMessages(validationErrors).map((message, index) => (
            <p key={`${message}-${index}`}>{message}</p>
          ))}
        </StatusMessage>
      )}

      {!schedulesQuery.isPending && activeSearch && schedulesQuery.data?.length === 0 && (
        <StatusMessage title="Tidak ada jadwal untuk pencarian ini">
          Coba tanggal atau arah perjalanan yang berbeda.
        </StatusMessage>
      )}

      {schedulesQuery.data && schedulesQuery.data.length > 0 && activeSearch && (
        <section ref={resultRef} aria-labelledby="result-heading" className="scroll-mt-6 space-y-4">
          <div>
            <h2 id="result-heading" className="text-xl font-extrabold">
              {schedulesQuery.data.length} jadwal untuk {originStation?.name || activeSearch.origin} → {destinationStation?.name || activeSearch.destination}
            </h2>
            <p className="mt-1 text-sm text-[#607080]">
              {formatIndonesianDate(activeSearch.date)}
            </p>
          </div>
          <div className="grid gap-3 lg:grid-cols-2">
            {schedulesQuery.data.map((schedule) => (
              <article key={schedule.schedule_id} className="rounded-xl border border-[#C9CFD6] bg-white p-4">
                <div className="flex items-start justify-between gap-4">
                  <div>
                    <p className="font-extrabold">{schedule.train.name}</p>
                    <p className="mt-1 text-xs text-[#607080]">
                      {formatTrainNumber(schedule.train.code)}
                    </p>
                  </div>
                  <p className="text-sm font-bold text-[#607080]">
                    {formatDuration(schedule.duration_minutes)}
                  </p>
                </div>
                <div className="mt-4 flex items-center gap-3">
                  <div>
                    <p className="text-xl font-extrabold">{formatTime(schedule.departure_at)}</p>
                    <p className="text-xs text-[#607080]">{schedule.origin.name}</p>
                  </div>
                  <div className="h-px flex-1 bg-[#C9CFD6]" />
                  <div className="text-right">
                    <p className="text-xl font-extrabold">{formatTime(schedule.arrival_at)}</p>
                    <p className="text-xs text-[#607080]">{schedule.destination.name}</p>
                  </div>
                </div>
                <div className="mt-4 grid gap-2 border-t border-[#C9CFD6] pt-3">
                  {schedule.fares.map((fare) => (
                    <div key={fare.class} className="flex items-center gap-3">
                      <span className="text-sm font-bold">{classLabel(fare.class)}</span>
                      <span className="ml-auto whitespace-nowrap font-extrabold">{formatCurrency(fare.price)}</span>
                      <button
                        type="button"
                        onClick={() => chooseFare(schedule, fare.class, fare.price)}
                        className="rounded-lg border border-[#C8102E] px-3 py-2 text-sm font-bold text-[#C8102E] hover:bg-[#FFF4F5] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
                      >
                        Pilih
                      </button>
                    </div>
                  ))}
                </div>
              </article>
            ))}
          </div>
        </section>
      )}
    </div>
  )
}
