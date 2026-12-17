import { Link, Outlet, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { Brand } from './Brand'

export function AppLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()

  const handleLogout = async () => {
    navigate('/', { replace: true })
    await logout()
  }

  return (
    <div className="flex min-h-screen flex-col bg-[#F3F5F7] text-[#1B2430]">
      <header className="border-b border-[#C9CFD6] bg-white">
        <div className="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between">
          <Brand />
          <nav aria-label="Navigasi utama" className="flex flex-wrap items-center gap-2 text-sm font-bold sm:gap-3">
            <Link className="rounded-md px-3 py-2 hover:bg-[#F3F5F7] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]" to="/">
              Cari jadwal
            </Link>
            {user ? (
              <>
                <Link className="rounded-md px-3 py-2 hover:bg-[#F3F5F7] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]" to="/profil">
                  Profil
                </Link>
                <Link className="rounded-md px-3 py-2 hover:bg-[#F3F5F7] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]" to="/pesanan">
                  Pesanan saya
                </Link>
                <button
                  type="button"
                  onClick={handleLogout}
                  className="rounded-md border border-[#C8102E] px-3 py-2 text-[#C8102E] hover:bg-[#FFF4F5] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]"
                >
                  Keluar
                </button>
              </>
            ) : (
              <>
                <Link className="rounded-md px-3 py-2 hover:bg-[#F3F5F7] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]" to="/masuk">
                  Masuk
                </Link>
                <Link className="rounded-md bg-[#C8102E] px-3 py-2 text-white hover:bg-[#A20D26] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]" to="/daftar">
                  Daftar
                </Link>
              </>
            )}
          </nav>
        </div>
      </header>
      <main className="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
        <Outlet />
      </main>
      <footer className="border-t border-[#C9CFD6] bg-white">
        <div className="mx-auto max-w-6xl px-4 py-6 text-sm text-[#607080]">
          Proyek portofolio, bukan situs resmi Whoosh. Semua data dan pembayaran adalah simulasi.
        </div>
      </footer>
    </div>
  )
}
