import { useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { StatusMessage } from '../components/StatusMessage'
import { usePageTitle } from '../hooks/usePageTitle'
import { ApiError, validationMessages } from '../lib/api'

interface AuthPageProps {
  mode: 'login' | 'register'
}

export function AuthPage({ mode }: AuthPageProps) {
  const { login, register } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState<ApiError | null>(null)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const state = location.state as { from?: string } | null
  const wasRedirected = Boolean(state?.from)

  usePageTitle(`${mode === 'register' ? 'Daftar' : 'Masuk'} - WHOOSH`)

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    setIsSubmitting(true)

    try {
      if (mode === 'register') {
        await register(name, email, password)
      } else {
        await login(email, password)
      }

      navigate(state?.from || '/profil', {
        replace: true,
        state: (location.state as { selection?: unknown } | null)?.selection,
      })
    } catch (caught) {
      setError(caught instanceof ApiError ? caught : new ApiError('Tidak dapat memproses permintaan.', 0))
    } finally {
      setIsSubmitting(false)
    }
  }

  const title = mode === 'register' ? 'Daftar akun' : 'Masuk'

  return (
    <div className="mx-auto max-w-md">
      <div className="rounded-xl border border-[#C9CFD6] bg-white p-6 sm:p-8">
        <h1 className="text-3xl font-extrabold">{title}</h1>
        <p className="mt-2 text-sm leading-6 text-[#607080]">
          {mode === 'register'
            ? 'Buat akun pelanggan untuk melanjutkan.'
            : wasRedirected
              ? 'Masuk untuk melanjutkan.'
              : 'Masuk ke akun pelanggan.'}
        </p>

        <form onSubmit={handleSubmit} className="mt-6 space-y-5" noValidate>
          {mode === 'register' && (
            <label className="block text-sm font-bold">
              Nama
              <input
                type="text"
                autoComplete="name"
                value={name}
                onChange={(event) => setName(event.target.value)}
                required
                className="mt-2 w-full rounded-lg border border-[#C9CFD6] px-3 py-3 focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
              />
            </label>
          )}
          <label className="block text-sm font-bold">
            Email
            <input
              type="email"
              autoComplete="email"
              value={email}
              onChange={(event) => setEmail(event.target.value)}
              required
              className="mt-2 w-full rounded-lg border border-[#C9CFD6] px-3 py-3 focus:border-[#C8102E] focus:outline-none focus:ring-2 focus:ring-[#C8102E]/20"
            />
          </label>
          <label className="block text-sm font-bold">
            Password
            <span className="mt-2 flex rounded-lg border border-[#C9CFD6] focus-within:border-[#C8102E] focus-within:ring-2 focus-within:ring-[#C8102E]/20">
              <input
                type={showPassword ? 'text' : 'password'}
                autoComplete={mode === 'register' ? 'new-password' : 'current-password'}
                value={password}
                minLength={8}
                onChange={(event) => setPassword(event.target.value)}
                required
                className="min-w-0 flex-1 rounded-lg px-3 py-3 focus:outline-none"
              />
              <button
                type="button"
                aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}
                aria-pressed={showPassword}
                onClick={() => setShowPassword((visible) => !visible)}
                className="px-3 text-sm font-bold text-[#607080] hover:text-[#C8102E] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
              >
                {showPassword ? 'Sembunyikan' : 'Tampilkan'}
              </button>
            </span>
          </label>

          {error && (
            <StatusMessage title={error.status === 429 ? 'Terlalu banyak permintaan.' : 'Permintaan gagal.'} tone="error">
              <p>{error.message}</p>
              {validationMessages(error.errors).map((message, index) => (
                <p key={`${message}-${index}`}>{message}</p>
              ))}
            </StatusMessage>
          )}

          <button
            type="submit"
            disabled={isSubmitting}
            className="w-full rounded-lg bg-[#C8102E] px-5 py-3 font-bold text-white hover:bg-[#A20D26] disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E] focus-visible:ring-offset-2"
          >
            {isSubmitting ? 'Memproses...' : title}
          </button>
        </form>

        <p className="mt-6 text-center text-sm text-[#607080]">
          {mode === 'register' ? 'Sudah punya akun?' : 'Belum punya akun?'}{' '}
          <Link className="font-bold text-[#C8102E] underline" to={mode === 'register' ? '/masuk' : '/daftar'}>
            {mode === 'register' ? 'Masuk' : 'Daftar'}
          </Link>
        </p>
      </div>
    </div>
  )
}
