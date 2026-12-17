import { Link } from 'react-router-dom'
import { usePageTitle } from '../hooks/usePageTitle'

export function NotFoundPage() {
  usePageTitle('Halaman Tidak Ditemukan - WHOOSH')

  return (
    <section className="mx-auto max-w-xl text-center">
      <h1 className="text-3xl font-extrabold">Halaman tidak ditemukan</h1>
      <Link className="mt-6 inline-block rounded-lg bg-[#C8102E] px-5 py-3 font-bold text-white" to="/">
        Kembali ke pencarian
      </Link>
    </section>
  )
}
