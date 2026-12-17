import { useAuth } from '../auth/useAuth'
import { usePageTitle } from '../hooks/usePageTitle'

export function ProfilePage() {
  const { user } = useAuth()
  usePageTitle('Profil - WHOOSH')

  return (
    <section className="mx-auto max-w-2xl rounded-xl border border-[#C9CFD6] bg-white p-6">
      <h1 className="text-3xl font-extrabold">Halo, {user?.name}</h1>
      <dl className="mt-6 divide-y divide-[#C9CFD6]">
        <div className="flex justify-between gap-4 py-4">
          <dt className="text-[#607080]">Email</dt>
          <dd className="font-bold">{user?.email}</dd>
        </div>
      </dl>
    </section>
  )
}
